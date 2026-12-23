<?php

namespace App\Http\Controllers\Admin;

use App\Application\Services\InstanceSettings;
use App\Http\Controllers\Controller;
use App\Infrastructure\Media\VipsImageProcessor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class ImageSettingsController extends Controller
{
    public function edit(InstanceSettings $settings, VipsImageProcessor $processor): View
    {
        $enabled = $settings->vipsEnabled();
        $path = $settings->vipsPath();

        return view('admin.images.edit', [
            'vipsEnabled' => $enabled,
            'vipsPath' => $path,
            'capability' => $enabled ? $processor->inspect($path) : null,
        ]);
    }

    public function update(Request $request, InstanceSettings $settings, VipsImageProcessor $processor): RedirectResponse
    {
        $data = $request->validate([
            'vips_enabled' => ['sometimes', 'boolean'],
            'vips_path' => ['required', 'string', 'max:1024', 'regex:~^(?:/([^/\x00-\x1F]+/)*)?vips$~D'],
        ]);
        $data['vips_enabled'] = $request->boolean('vips_enabled');
        if ($data['vips_enabled']) {
            $error = $processor->inspect($data['vips_path'])['error'];
            if ($error !== null) {
                throw ValidationException::withMessages([
                    'vips_path' => __('openbook.admin.settings.vips_error_'.$error),
                ]);
            }
        }

        DB::transaction(fn () => $settings->update($data, $request->user()));

        return redirect()->route('admin.images.edit')->with('status', __('openbook.admin.settings.saved'));
    }
}
