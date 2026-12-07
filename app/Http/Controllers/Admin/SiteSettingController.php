<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SiteSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SiteSettingController extends Controller
{
    public function edit(): View
    {
        $groups = config('site.groups', []);

        $values = [];
        foreach ($groups as $group) {
            foreach (array_keys($group['fields']) as $key) {
                $values[$key] = SiteSetting::get($key);
            }
        }

        return view('admin.settings.edit', [
            'groups' => $groups,
            'values' => $values,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $groups = config('site.groups', []);
        $validator = Validator::make([], []);
        $data = [];
        $input = $request->input('settings', []);

        // Setting keys contain dots (for example "contact.email"), so the form
        // submits them inside a "settings" array where the dots are preserved.
        foreach ($groups as $group) {
            foreach ($group['fields'] as $key => $field) {
                $value = $input[$key] ?? null;

                $fieldValidator = Validator::make(['value' => $value], [
                    'value' => $this->rules($field),
                ]);

                if ($fieldValidator->fails()) {
                    $validator->errors()->add($key, $fieldValidator->errors()->first('value'));

                    continue;
                }

                $data[$key] = $value;
            }
        }

        if ($validator->errors()->isNotEmpty()) {
            throw new ValidationException($validator);
        }

        foreach ($data as $key => $value) {
            SiteSetting::put($key, $value);
        }

        return redirect()
            ->route('admin.settings.edit')
            ->with('success', 'Pengaturan situs berhasil disimpan.');
    }

    /**
     * @param  array<string, mixed>  $field
     * @return list<string>
     */
    private function rules(array $field): array
    {
        $max = 'max:'.$this->maxLength($field);

        return match ($field['type'] ?? 'text') {
            'email' => ['nullable', 'email', $max],
            'url' => ['nullable', 'url', $max],
            default => ['nullable', 'string', $max],
        };
    }

    /**
     * @param  array<string, mixed>  $field
     */
    private function maxLength(array $field): int
    {
        return (int) ($field['max'] ?? 500);
    }
}
