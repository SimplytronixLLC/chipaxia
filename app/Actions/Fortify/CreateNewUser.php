<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\User;
use App\Support\Notify;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    /**
     * Validate and create a newly registered user.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        Validator::make($input, [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
            'account_type' => ['required', Rule::in(User::ACCOUNT_TYPES)],
            'company' => ['required', 'string', 'min:2', 'max:160'],
            'phone' => ['required', 'string', 'max:40', 'regex:/^\+?[0-9 ().-]{7,}$/'],
        ], [
            'phone.regex' => 'Please enter a valid phone number.',
        ])->validate();

        $user = User::create([
            'name' => $input['name'],
            'email' => $input['email'],
            'password' => $input['password'],
            'account_type' => $input['account_type'],
            'company' => $input['company'],
            'phone' => $input['phone'],
        ]);

        Notify::send(
            config('chipaxia.info_email'),
            "New sign-up: {$user->company} ({$user->account_type})",
            implode("\n", [
                "Name: {$user->name}",
                "Company: {$user->company}",
                "Type: {$user->account_type}",
                "Email: {$user->email}",
                "Phone: {$user->phone}",
                '',
                'Review: '.url('/admin/users'),
            ]),
            $user->email,
        );

        return $user;
    }
}
