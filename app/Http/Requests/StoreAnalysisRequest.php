<?php

namespace App\Http\Requests;

use App\Enums\ProposalStatus;
use App\Models\Target;
use App\Models\Vector;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreAnalysisRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'target_id' => ['required', 'integer', Rule::exists('targets', 'id')->where('status', ProposalStatus::Active->value)],
            'vector_id' => ['nullable', 'integer', Rule::exists('vectors', 'id')->where('status', ProposalStatus::Active->value)],
            // Return to the page the run was started from (the map) instead of opening the analysis.
            'stay' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'target_id.exists' => 'Choose an active target.',
            'vector_id.exists' => 'Choose an active vector.',
        ];
    }

    /**
     * Get the "after" validation callables for the request.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty() || ! $this->filled('vector_id')) {
                    return;
                }

                $vector = Vector::findOrFail($this->integer('vector_id'));

                if (! $vector->appliesTo(Target::findOrFail($this->integer('target_id')))) {
                    $validator->errors()->add('vector_id', __('This vector only applies to targets in :state.', [
                        'state' => $vector->state?->label(),
                    ]));
                }
            },
        ];
    }
}
