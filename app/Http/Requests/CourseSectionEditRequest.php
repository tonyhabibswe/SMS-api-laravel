<?php

namespace App\Http\Requests;

use App\Services\Curves\Curve;
use Illuminate\Foundation\Http\FormRequest;

class CourseSectionEditRequest extends FormRequest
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
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // Left out keeps the section code, so the gradebook can save the
            // curve on its own
            'sectionCode' => 'sometimes|required|string|max:2',
            // The old field, until the UI sends curve: AVERAGE_BASED keeps the
            // section's curve, or gives one without a curve the class-average
            // curve it stood for. curve wins when both are sent.
            'curveAlgorithm' => 'nullable|string|in:AVERAGE_BASED',
            // Left out keeps the curve; null removes it
            ...Curve::validationRules(),
        ];
    }

    /**
     * Get custom validation messages.
     */
    public function messages(): array
    {
        return Curve::validationMessages();
    }

    /**
     * Get custom attribute names for the other messages.
     */
    public function attributes(): array
    {
        return Curve::validationAttributes();
    }
}
