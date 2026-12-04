<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SettingController extends Controller
{
    public function index(): Response
    {
        $settings = Setting::query()
            ->orderBy('key')
            ->get()
            ->map(fn (Setting $s): array => [
                'key' => $s->key,
                'value' => $s->value,
                'display_value' => is_array($s->value) ? json_encode($s->value) : (string) $s->value,
                'updated_at' => $s->updated_at?->format('d M Y H:i'),
            ])
            ->all();

        return Inertia::render('Admin/Settings/Index', [
            'settings' => $settings,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'key' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9_.-]+$/i'],
            'value' => ['required', 'string', 'max:2000'],
        ]);

        Setting::set($validated['key'], $this->parseValue($validated['value']));

        return back()->with('success', "Pengaturan {$validated['key']} berhasil disimpan.");
    }

    public function update(Request $request, Setting $setting): RedirectResponse
    {
        $validated = $request->validate([
            'value' => ['required', 'string', 'max:2000'],
        ]);

        $setting->update([
            'value' => $this->parseValue($validated['value']),
        ]);

        return back()->with('success', "Pengaturan {$setting->key} berhasil diperbarui.");
    }

    private function parseValue(string $raw): mixed
    {
        $trimmed = trim($raw);

        if (is_numeric($trimmed)) {
            return str_contains($trimmed, '.') ? (float) $trimmed : (int) $trimmed;
        }

        if ($trimmed === 'true') {
            return true;
        }

        if ($trimmed === 'false') {
            return false;
        }

        if ((str_starts_with($trimmed, '[') && str_ends_with($trimmed, ']'))
            || (str_starts_with($trimmed, '{') && str_ends_with($trimmed, '}'))) {
            $decoded = json_decode($trimmed, true);

            if (json_last_error() === JSON_ERROR_NONE) {
                return $decoded;
            }
        }

        return $trimmed;
    }
}
