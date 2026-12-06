<?php

namespace App\Http\Requests;

use App\Domain\Deals\AddonCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class HireRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manageApplications', $this->route('campaign'));
    }

    public function rules(): array
    {
        return [
            'addons' => ['nullable', 'array'],
            'addons.*.code' => ['required', 'string', 'max:40'],
            'addons.*.rate' => ['nullable', 'integer', 'in:30,40,50'],
            'milestone_mode' => ['nullable', 'string', 'in:full_upfront,split_50_50'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            foreach ((array) $this->input('addons', []) as $addon) {
                if (! AddonCatalog::isKnown((string) ($addon['code'] ?? ''))) {
                    $v->errors()->add('addons', 'Unknown add-on code: '.($addon['code'] ?? ''));
                }
            }
        });
    }

    /** Normalised add-ons: [['code' => ..., 'meta' => [...]], ...] */
    public function addons(): array
    {
        $out = [];
        foreach ((array) $this->input('addons', []) as $addon) {
            $meta = [];
            if (isset($addon['rate'])) {
                $meta['rate'] = (int) $addon['rate'];
            }
            $out[] = ['code' => $addon['code'], 'meta' => $meta];
        }

        return $out;
    }
}
