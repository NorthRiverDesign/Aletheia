<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\LinkKind;
use App\Enums\UsState;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBusinessLinkRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request. An address needs its street; people and
     * organizations need a name. Every link needs the public record it comes from.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::enum(LinkKind::class)],
            'name' => ['exclude_if:kind,address', 'required', 'string', 'max:255'],
            'role' => ['nullable', 'string', 'max:80'],
            'street' => ['required_if:kind,address', 'nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:120'],
            'state' => ['nullable', Rule::enum(UsState::class)],
            'zip5' => ['nullable', 'regex:/^\d{5}$/'],
            'detail' => ['nullable', 'string', 'max:1000'],
            'source_url' => ['required', 'url:http,https', 'max:2048'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'zip5.regex' => __('Enter a five-digit ZIP code.'),
            'source_url.required' => __('Link the public record this comes from.'),
        ];
    }
}
