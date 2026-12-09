export interface ImageCompressionOptions {
  /** Maximum width or height in pixels while preserving aspect ratio. */
  maxDimension?: number
  /** Lossy output quality between 0.1 and 0.95. */
  quality?: number
  /** Skip re-encoding if file is already below this byte threshold and within maxDimension. */
  skipBelowBytes?: number
}

const COMPRESSIBLE_IMAGE_MIMES = new Set([
  'image/jpeg',
  'image/jpg',
  'image/png',
  'image/webp',
])

const replaceFileExtension = (name: string, nextExt: string): string => {
  const cleanExt = nextExt.replace(/^\./, '')
  if (/\.[^.]+$/.test(name)) {
    return name.replace(/\.[^.]+$/, `.${cleanExt}`)
  }
  return `${name}.${cleanExt}`
}

const canvasToBlob = (
  canvas: HTMLCanvasElement,
  mimeType: string,
  quality: number,
): Promise<Blob | null> =>
  new Promise((resolve) => {
    canvas.toBlob((blob) => resolve(blob), mimeType, quality)
  })

const loadImageElement = (file: File): Promise<HTMLImageElement> =>
  new Promise((resolve, reject) => {
    const objectUrl = URL.createObjectURL(file)
    const img = new Image()
    img.onload = () => {
      URL.revokeObjectURL(objectUrl)
      resolve(img)
    }
    img.onerror = (err) => {
      URL.revokeObjectURL(objectUrl)
      reject(err)
    }
    img.src = objectUrl
  })

/**
 * Automatically downscale and compress oversized raster images (JPG/PNG/WEBP)
 * in the browser before upload. Keeps PDFs untouched, preserves document text
 * clarity (default max 2000px), never inflates file size, and falls back to the
 * original file if browser canvas APIs are unavailable.
 */
export async function compressImageForUpload(
  file: File,
  options: ImageCompressionOptions = {},
): Promise<File> {
  if (typeof document === 'undefined' || !file || !COMPRESSIBLE_IMAGE_MIMES.has(file.type.toLowerCase())) {
    return file
  }

  const maxDimension = options.maxDimension ?? 2000
  const quality = options.quality ?? 0.82
  const skipBelowBytes = options.skipBelowBytes ?? 250 * 1024

  let bitmap: ImageBitmap | null = null

  try {
    let source: CanvasImageSource
    let width = 0
    let height = 0

    if (typeof createImageBitmap === 'function') {
      bitmap = await createImageBitmap(file)
      source = bitmap
      width = bitmap.width
      height = bitmap.height
    } else {
      const img = await loadImageElement(file)
      source = img
      width = img.naturalWidth || img.width
      height = img.naturalHeight || img.height
    }

    if (width <= 0 || height <= 0) {
      return file
    }

    const longestSide = Math.max(width, height)
    const scale = longestSide > maxDimension ? maxDimension / longestSide : 1

    if (scale === 1 && file.size <= skipBelowBytes) {
      return file
    }

    const targetWidth = Math.max(1, Math.round(width * scale))
    const targetHeight = Math.max(1, Math.round(height * scale))

    const canvas = document.createElement('canvas')
    canvas.width = targetWidth
    canvas.height = targetHeight

    const ctx = canvas.getContext('2d')
    if (!ctx) {
      return file
    }

    ctx.imageSmoothingEnabled = true
    ctx.imageSmoothingQuality = 'high'
    ctx.drawImage(source, 0, 0, targetWidth, targetHeight)

    // Prefer WebP for maximum clarity-per-KB; fall back to JPEG if canvas lacks WebP export
    let blob = await canvasToBlob(canvas, 'image/webp', quality)
    let targetMime = 'image/webp'
    let targetExt = 'webp'

    if (!blob || blob.type !== 'image/webp') {
      // Fill white background before JPEG export so transparent PNGs don't turn black
      ctx.save()
      ctx.globalCompositeOperation = 'destination-over'
      ctx.fillStyle = '#ffffff'
      ctx.fillRect(0, 0, targetWidth, targetHeight)
      ctx.restore()

      blob = await canvasToBlob(canvas, 'image/jpeg', quality)
      targetMime = 'image/jpeg'
      targetExt = 'jpg'
    }

    if (!blob || blob.size === 0) {
      return file
    }

    // Never upload a larger file than the user originally selected
    const meaningfulSavings = scale < 1 ? blob.size < file.size : blob.size < file.size * 0.95
    if (!meaningfulSavings) {
      return file
    }

    return new File([blob], replaceFileExtension(file.name, targetExt), {
      type: targetMime,
      lastModified: file.lastModified,
    })
  } catch {
    return file
  } finally {
    bitmap?.close()
  }
}
