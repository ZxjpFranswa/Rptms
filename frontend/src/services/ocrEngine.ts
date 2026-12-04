/**
 * Client-side OCR engine powered by lazily-loaded Tesseract.js (WebAssembly)
 * and PDF.js (page-to-canvas rendering). Runs 100% in the browser with zero
 * backend dependencies or API keys.
 */

export interface OcrProgressUpdate {
  stage: 'loading_engine' | 'rendering_pdf' | 'preprocessing' | 'recognizing' | 'parsing'
  progress: number // 0 - 100
  message: string
}

export interface OcrRawResult {
  text: string
  confidence: number // 0 - 100
  pagesScanned: number
  durationMs: number
}

export interface RunOcrOptions {
  mimeType?: string | null
  fileName?: string | null
  maxPdfPages?: number
  onProgress?: (update: OcrProgressUpdate) => void
  signal?: AbortSignal
}

type TesseractWorkerInstance = Awaited<
  ReturnType<(typeof import('tesseract.js'))['createWorker']>
>

let cachedWorker: TesseractWorkerInstance | null = null
let workerInitPromise: Promise<TesseractWorkerInstance> | null = null
let activeTesseractLogger: ((msg: { status?: string; progress?: number }) => void) | null = null
let localTessdataAvailable: boolean | null = null

const checkLocalTessdata = async (): Promise<boolean> => {
  if (localTessdataAvailable !== null) return localTessdataAvailable
  try {
    const res = await fetch('/tessdata/eng.traineddata.gz', { method: 'HEAD' })
    const ct = res.headers.get('content-type') || ''
    // Vite SPA dev server returns 200 text/html for missing static files — verify it's not HTML
    localTessdataAvailable = res.ok && !ct.toLowerCase().includes('text/html')
  } catch {
    localTessdataAvailable = false
  }
  return localTessdataAvailable
}

const getOrCreateWorker = async (
  onProgress?: (update: OcrProgressUpdate) => void,
): Promise<TesseractWorkerInstance> => {
  if (cachedWorker) return cachedWorker
  if (workerInitPromise) return workerInitPromise

  workerInitPromise = (async () => {
    onProgress?.({
      stage: 'loading_engine',
      progress: 8,
      message: 'Loading OCR engine (first run downloads & caches English model)...',
    })

    const [{ createWorker }, hasLocalData] = await Promise.all([
      import('tesseract.js'),
      checkLocalTessdata(),
    ])

    activeTesseractLogger = (msg) => {
      if (msg.status === 'loading language traineddata') {
        const pct = Math.round(10 + (msg.progress ?? 0) * 18)
        onProgress?.({
          stage: 'loading_engine',
          progress: pct,
          message: 'Downloading & caching English OCR model...',
        })
      }
    }

    const worker = await createWorker('eng', 1, {
      logger: (msg: { status?: string; progress?: number }) => {
        activeTesseractLogger?.(msg)
      },
      ...(hasLocalData ? { langPath: '/tessdata' } : {}),
    })
    cachedWorker = worker
    return worker
  })()

  try {
    return await workerInitPromise
  } catch (err) {
    workerInitPromise = null
    cachedWorker = null
    throw err
  }
}

export const terminateOcrWorker = async (): Promise<void> => {
  const worker = cachedWorker
  cachedWorker = null
  workerInitPromise = null
  activeTesseractLogger = null
  if (worker) {
    try {
      await worker.terminate()
    } catch {
      // Ignore cleanup errors
    }
  }
}

const assertNotAborted = (signal?: AbortSignal) => {
  if (signal?.aborted) {
    throw new DOMException('OCR scan cancelled.', 'AbortError')
  }
}

/**
 * Applies grayscale + gentle contrast normalization onto a canvas
 * to improve Tesseract accuracy on scanned titles, survey plans, and ID photos.
 */
const preprocessCanvasForOcr = (sourceCanvas: HTMLCanvasElement): HTMLCanvasElement => {
  const ctx = sourceCanvas.getContext('2d', { willReadFrequently: true })
  if (!ctx) return sourceCanvas

  const { width, height } = sourceCanvas
  if (width === 0 || height === 0) return sourceCanvas

  const imgData = ctx.getImageData(0, 0, width, height)
  const data = imgData.data
  const contrast = 1.28

  for (let i = 0; i < data.length; i += 4) {
    const r = data[i]
    const g = data[i + 1]
    const b = data[i + 2]
    const gray = 0.299 * r + 0.587 * g + 0.114 * b
    const adjusted = Math.max(0, Math.min(255, (gray - 128) * contrast + 128))
    data[i] = adjusted
    data[i + 1] = adjusted
    data[i + 2] = adjusted
  }

  ctx.putImageData(imgData, 0, 0)
  return sourceCanvas
}

const blobToPreparedCanvas = async (blob: Blob): Promise<HTMLCanvasElement> => {
  const url = URL.createObjectURL(blob)
  try {
    const img = await new Promise<HTMLImageElement>((resolve, reject) => {
      const el = new Image()
      el.onload = () => resolve(el)
      el.onerror = () => reject(new Error('Could not decode image for OCR scanning.'))
      el.src = url
    })

    const naturalW = img.naturalWidth || img.width
    const naturalH = img.naturalHeight || img.height
    if (!naturalW || !naturalH) {
      throw new Error('Image dimensions could not be read.')
    }

    // Upscale low-resolution captures so small printed text reads cleanly; cap huge photos for speed
    let scale = 1
    if (naturalW < 1200) {
      scale = Math.min(2.2, 1600 / naturalW)
    } else if (naturalW > 2400) {
      scale = 2200 / naturalW
    }

    const canvas = document.createElement('canvas')
    canvas.width = Math.round(naturalW * scale)
    canvas.height = Math.round(naturalH * scale)
    const ctx = canvas.getContext('2d', { willReadFrequently: true })
    if (!ctx) {
      throw new Error('Canvas 2D context is unavailable in this browser.')
    }

    ctx.fillStyle = '#ffffff'
    ctx.fillRect(0, 0, canvas.width, canvas.height)
    ctx.drawImage(img, 0, 0, canvas.width, canvas.height)

    return preprocessCanvasForOcr(canvas)
  } finally {
    URL.revokeObjectURL(url)
  }
}

const pdfBlobToCanvases = async (
  blob: Blob,
  maxPages: number,
  onProgress?: (update: OcrProgressUpdate) => void,
  signal?: AbortSignal,
): Promise<HTMLCanvasElement[]> => {
  onProgress?.({
    stage: 'rendering_pdf',
    progress: 16,
    message: 'Loading PDF renderer...',
  })

  const [pdfjsLib, workerModule] = await Promise.all([
    import('pdfjs-dist'),
    import('pdfjs-dist/build/pdf.worker.min.mjs?url'),
  ])

  pdfjsLib.GlobalWorkerOptions.workerSrc = workerModule.default

  const arrayBuffer = await blob.arrayBuffer()
  assertNotAborted(signal)

  const loadingTask = pdfjsLib.getDocument({ data: new Uint8Array(arrayBuffer) })
  const pdf = await loadingTask.promise
  const totalPages = Math.min(pdf.numPages, Math.max(1, maxPages))
  const canvases: HTMLCanvasElement[] = []

  for (let pageNum = 1; pageNum <= totalPages; pageNum++) {
    assertNotAborted(signal)
    onProgress?.({
      stage: 'rendering_pdf',
      progress: Math.round(18 + (pageNum / totalPages) * 14),
      message: `Rendering PDF page ${pageNum} of ${totalPages}...`,
    })

    const page = await pdf.getPage(pageNum)
    const viewport = page.getViewport({ scale: 2.0 })
    const canvas = document.createElement('canvas')
    canvas.width = Math.round(viewport.width)
    canvas.height = Math.round(viewport.height)
    const ctx = canvas.getContext('2d', { willReadFrequently: true })
    if (!ctx) continue

    ctx.fillStyle = '#ffffff'
    ctx.fillRect(0, 0, canvas.width, canvas.height)

    await page.render({ canvasContext: ctx, viewport }).promise
    canvases.push(preprocessCanvasForOcr(canvas))
  }

  return canvases
}

const resolveSourceToBlob = async (
  source: File | Blob | string,
): Promise<{ blob: Blob; mimeType: string; fileName: string }> => {
  if (source instanceof File) {
    return {
      blob: source,
      mimeType: source.type || '',
      fileName: source.name || '',
    }
  }
  if (source instanceof Blob) {
    return {
      blob: source,
      mimeType: source.type || '',
      fileName: '',
    }
  }

  const response = await fetch(source)
  if (!response.ok) {
    throw new Error('Could not load the document file for OCR scanning.')
  }
  const blob = await response.blob()
  return {
    blob,
    mimeType: blob.type || '',
    fileName: '',
  }
}

const isPdfSource = (mimeType: string, fileName: string): boolean => {
  return (
    mimeType.toLowerCase().includes('pdf') || fileName.trim().toLowerCase().endsWith('.pdf')
  )
}

/**
 * Runs client-side OCR on an uploaded image (JPG/PNG/WEBP) or PDF (first 1-2 pages).
 */
export async function runOcrOnSource(
  source: File | Blob | string,
  options: RunOcrOptions = {},
): Promise<OcrRawResult> {
  const startedAt = performance.now()
  const { onProgress, signal, maxPdfPages = 2 } = options

  assertNotAborted(signal)

  const resolved = await resolveSourceToBlob(source)
  const mimeType = options.mimeType || resolved.mimeType
  const fileName = options.fileName || resolved.fileName

  assertNotAborted(signal)

  let canvases: HTMLCanvasElement[]
  if (isPdfSource(mimeType, fileName)) {
    canvases = await pdfBlobToCanvases(resolved.blob, maxPdfPages, onProgress, signal)
  } else {
    onProgress?.({
      stage: 'preprocessing',
      progress: 24,
      message: 'Preparing and enhancing image scan...',
    })
    canvases = [await blobToPreparedCanvas(resolved.blob)]
  }

  if (canvases.length === 0) {
    throw new Error('No readable pages were found in this document.')
  }

  assertNotAborted(signal)
  const worker = await getOrCreateWorker(onProgress)
  assertNotAborted(signal)

  const pageTexts: string[] = []
  const pageConfidences: number[] = []

  for (let i = 0; i < canvases.length; i++) {
    assertNotAborted(signal)
    const pageIndex = i
    const total = canvases.length

    activeTesseractLogger = (msg) => {
      if (msg.status === 'recognizing text') {
        const base = 34 + (pageIndex / total) * 60
        const span = 60 / total
        const pct = Math.min(96, Math.round(base + (msg.progress ?? 0) * span))
        onProgress?.({
          stage: 'recognizing',
          progress: pct,
          message:
            total > 1
              ? `Recognizing text on page ${pageIndex + 1} of ${total} (${Math.round((msg.progress ?? 0) * 100)}%)...`
              : `Recognizing text (${Math.round((msg.progress ?? 0) * 100)}%)...`,
        })
      }
    }

    onProgress?.({
      stage: 'recognizing',
      progress: Math.round(34 + (pageIndex / total) * 60),
      message:
        total > 1
          ? `Recognizing text on page ${pageIndex + 1} of ${total}...`
          : 'Recognizing text from document...',
    })

    const result = await worker.recognize(canvases[i])
    pageTexts.push((result.data.text || '').trim())
    pageConfidences.push(Number(result.data.confidence) || 0)
  }

  activeTesseractLogger = null
  assertNotAborted(signal)

  onProgress?.({
    stage: 'parsing',
    progress: 98,
    message: 'Extracting property & identity fields...',
  })

  const avgConfidence =
    pageConfidences.length > 0
      ? Math.round(pageConfidences.reduce((sum, c) => sum + c, 0) / pageConfidences.length)
      : 0

  return {
    text: pageTexts.filter(Boolean).join('\n\n--- PAGE BREAK ---\n\n'),
    confidence: avgConfidence,
    pagesScanned: canvases.length,
    durationMs: Math.round(performance.now() - startedAt),
  }
}
