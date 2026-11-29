<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class SettingController extends Controller
{
    private const KEY = 'rptms';

    public function show(): JsonResponse
    {
        $setting = Setting::query()->find(self::KEY);

        return response()->json(array_merge($this->defaults(), is_array($setting?->value) ? $setting->value : []));
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'municipalityName' => ['sometimes', 'string'],
            'officeName' => ['sometimes', 'string'],
            'fiscalYear' => ['sometimes', 'integer'],
            'sessionTimeout' => ['sometimes', 'integer', 'min:5', 'max:480'],
            'emailNotifications' => ['sometimes', 'boolean'],
            'autoForwardCleanOnlineFilings' => ['sometimes', 'boolean'],
            'autoInitializeDraftAssessment' => ['sometimes', 'boolean'],
        ]);

        $current = array_merge($this->defaults(), Setting::query()->find(self::KEY)?->value ?? []);
        $merged = array_merge($current, $data);

        Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => $merged]);
        Cache::forget('rptms_session_timeout_minutes');

        return response()->json($merged);
    }

    private function defaults(): array
    {
        return [
            'municipalityName' => 'Municipality of Magarao',
            'officeName' => "Municipal Assessor's Office",
            'fiscalYear' => (int) date('Y'),
            'sessionTimeout' => 30,
            'emailNotifications' => true,
            'autoForwardCleanOnlineFilings' => false,
            'autoInitializeDraftAssessment' => true,
        ];
    }
}
