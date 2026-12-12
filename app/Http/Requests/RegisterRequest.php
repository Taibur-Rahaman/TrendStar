<?php

namespace App\Http\Requests;

use App\Domain\Referral\SourceAttributionService;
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
            // "Where did you hear about TrendStar?" — mandatory at signup.
            // Stored neutrally (see RegisterController); a "friend" answer
            // needs the friend's name or phone, same rule as the
            // standalone answer form.
            'source' => ['required', 'string', 'in:'.implode(',', SourceAttributionService::SOURCES)],
            'friend_name' => ['nullable', 'string', 'max:120'],
            'friend_phone' => ['nullable', 'string', 'max:32'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($this->filled('phone_raw') && $this->input('phone') === null) {
                    $validator->errors()->add('phone', 'Enter a valid mobile number, for example 01712345678 or +8801712345678.');
                }

                if ($this->input('source') === 'friend') {
                    if (trim((string) $this->input('friend_name')) === '' && trim((string) $this->input('friend_phone')) === '') {
                        $validator->errors()->add('friend_name', 'Tell us the friend’s name or phone number.');
                    }

                    $phone = $this->input('friend_phone');

                    if (is_string($phone) && trim($phone) !== '' && Phone::normalize($phone) === null) {
                        $validator->errors()->add('friend_phone', 'That phone number doesn’t look right.');
                    }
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
            'source.required' => 'Tell us where you heard about TrendStar.',
        ];
    }
}
