<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreChallengePoolRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The brand profile is the gate: only an account with a brand
        // profile can open a challenge pool.
        return $this->user()->brandProfile !== null;
    }

    public function rules(): array
    {
        $min = (int) config('live_challenge_gifting.challenge_min_participants', 10);
        $max = (int) config('live_challenge_gifting.challenge_max_participants', 20);

        return [
            'hashtag' => ['required', 'string', 'max:100'],
            'theme' => ['required', 'string', 'max:255'],
            'participant_limit' => ['required', 'integer', "min:{$min}", "max:{$max}"],
            'pool_amount' => ['required', 'integer', 'min:1', 'max:100000000'],
            'participation_pay' => ['required', 'integer', 'min:0', 'max:100000000'],
            'entry_deadline' => ['required', 'date', 'after:now'],
        ];
    }
}
