<?php

namespace App\Http\Requests;

use App\Models\User;
use App\Support\BusinessContext;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePortalUserRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $businessId = BusinessContext::resolve()->id;

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'min:8'],
            'role' => ['required', Rule::in([User::ROLE_SHOP_ADMIN, User::ROLE_LOCATION_MANAGER])],
            'location_ids' => ['required_if:role,'.User::ROLE_LOCATION_MANAGER, 'array'],
            'location_ids.*' => [Rule::exists('locations', 'id')->where('business_id', $businessId)],
        ];
    }
}
