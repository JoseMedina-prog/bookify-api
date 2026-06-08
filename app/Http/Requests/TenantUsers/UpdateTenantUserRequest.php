<?php

namespace App\Http\Requests\TenantUsers;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTenantUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:255'],
            'role' => ['sometimes', Rule::in([
                User::ROLE_OWNER,
                User::ROLE_ADMIN,
                User::ROLE_RECEPTIONIST,
                User::ROLE_STAFF,
            ])],
        ];
    }
}
