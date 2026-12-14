<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name'      => ['sometimes', 'string', 'max:255'],

            // An owner's email is their login. Letting them change it here would
            // mean the next login OTP goes to an address nobody has verified —
            // one typo and the owner is locked out of their own gym. Changing a
            // login identity needs its own OTP-verified flow, which we have not
            // built yet, so for now owners cannot change it at all.
            //
            // The unique check is scoped by role to match the DB index, which is
            // on (email, role) — the same person may be a traveler and an owner.
            'email'     => [
                'sometimes',
                'nullable',
                'email',
                'max:255',
                Rule::prohibitedIf($this->user()->isOwner()),
                Rule::unique('users', 'email')
                    ->where('role', $this->user()->role)
                    ->ignore($this->user()->id),
            ],
            // Nullable so a gym owner, who signs up with email, can clear it.
            'phone'     => ['sometimes', 'nullable', 'digits:10', Rule::unique('users', 'phone')->ignore($this->user()->id)],
            'home_city' => ['sometimes', 'nullable', 'string', 'max:255'],
            'avatar'    => ['sometimes', 'nullable', 'image', 'max:2048'],
        ];
    }

    public function messages(): array
    {
        return [
            'email.unique'     => 'This email is already in use.',
            'email.prohibited' => 'Your email address is your login. Please contact support to change it.',
            'phone.digits'   => 'Mobile number must be exactly 10 digits.',
            'phone.unique'   => 'This mobile number is already in use.',
            'avatar.image'   => 'Profile photo must be an image.',
            'avatar.max'     => 'Profile photo must be under 2MB.',
        ];
    }
}
