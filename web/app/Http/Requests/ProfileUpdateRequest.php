<?php

namespace App\Http\Requests;

use App\Models\User;
use App\Support\Nickname;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $user = $this->user();
        $nameUnchanged = is_string($this->input('name')) && $this->input('name') === $user->name;

        return [
            // Существующий ник сохраняем как есть; новые правила — только при смене.
            'name' => $nameUnchanged
                ? ['required', 'string', 'max:255']
                : [...Nickname::rules(), Rule::unique(User::class)->ignore($user->id)],
            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                Rule::unique(User::class)->ignore($user->id),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Укажите ник.',
            'name.min' => 'Ник должен содержать не меньше '.Nickname::MIN_LENGTH.' символов.',
            'name.max' => 'Ник не длиннее '.Nickname::MAX_LENGTH.' символов.',
            'name.regex' => 'Ник может содержать только латинские буквы, цифры и нижнее подчёркивание.',
            'name.unique' => 'Такой ник уже занят.',
            'email.required' => 'Укажите email.',
            'email.email' => 'Укажите корректный email.',
            'email.unique' => 'Этот email уже занят.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'ник',
            'email' => 'email',
        ];
    }
}
