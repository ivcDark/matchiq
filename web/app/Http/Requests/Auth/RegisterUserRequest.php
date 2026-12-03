<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use App\Support\Nickname;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class RegisterUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => [...Nickname::rules(), 'unique:'.User::class],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'password' => ['required', 'confirmed', Password::defaults()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Укажите ник для рейтинга.',
            'name.min' => 'Ник должен содержать не меньше '.Nickname::MIN_LENGTH.' символов.',
            'name.max' => 'Ник не длиннее '.Nickname::MAX_LENGTH.' символов.',
            'name.regex' => 'Ник может содержать только латинские буквы, цифры и нижнее подчёркивание.',
            'name.unique' => 'Такой ник уже занят.',
            'email.required' => 'Укажите email.',
            'email.email' => 'Укажите корректный email.',
            'email.unique' => 'Этот email уже зарегистрирован.',
            'password.required' => 'Придумайте пароль.',
            'password.confirmed' => 'Пароли не совпадают.',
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
            'password' => 'пароль',
        ];
    }
}
