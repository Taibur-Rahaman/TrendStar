<?php

namespace App\Http\Requests;

use App\Enums\Mode;
use App\Support\Phone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => $this->filled('email') ? mb_strtolower(trim((string) $this->input('email'))) : null,
            'phone_raw' => $this->input('phone'),
            'phone' => Phone::normalize($this->input('phone')),
        ]);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['nullable', 'email:rfc', 'max:190', 'unique:users,email', 'required_without:phone'],
            'phone' => ['nullable', 'string', 'max:20', 'unique:users,phone', 'required_without:email'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
            'intent' => ['required', Rule::enum(Mode::class)],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($this->filled('phone_raw') && $this->input('phone') === null) {
                    $validator->errors()->add('phone', 'Enter a valid mobile number, for example 01712345678 or +8801712345678.');
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'email.required_without' => 'Enter an email address or a phone number.',
            'phone.required_without' => 'Enter an email address or a phone number.',
            'phone.unique' => 'An account with this phone number already exists.',
            'intent.required' => 'Choose whether you want to work as a creator or hire as a brand.',
        ];
    }
}
