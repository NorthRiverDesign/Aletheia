<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\UsState;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBusinessRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'address' => ['required', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:120'],
            'state' => ['required', Rule::enum(UsState::class)],
            'zip5' => ['nullable', 'regex:/^\d{5}$/'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'deep_dive' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['zip5.regex' => __('Enter a five-digit ZIP code.')];
    }

    /**
     * The fields a business is added with.
     *
     * @return array{name: string, address: string, city: string|null, state: UsState, zip5: string|null, notes: string|null}
     */
    public function business(): array
    {
        return [
            'name' => trim($this->string('name')->toString()),
            'address' => trim($this->string('address')->toString()),
            'city' => $this->filled('city') ? trim($this->string('city')->toString()) : null,
            'state' => UsState::from($this->string('state')->toString()),
            'zip5' => $this->filled('zip5') ? $this->string('zip5')->toString() : null,
            'notes' => $this->filled('notes') ? trim($this->string('notes')->toString()) : null,
        ];
    }
}
