<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\AnalyticsEventType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAnalyticsEventsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'visitorId' => ['required', 'uuid'],
            'sessionId' => ['required', 'uuid'],
            'referrer' => ['nullable', 'string', 'max:2048'],
            'events' => ['required', 'array', 'min:1', 'max:25'],
            'events.*.id' => ['required', 'uuid'],
            'events.*.type' => ['required', Rule::enum(AnalyticsEventType::class)],
            'events.*.occurredAt' => ['required', 'date'],
            'events.*.path' => ['required', 'string', 'max:500', 'regex:/^\/[\pL\pN\-._~!$&\'()*+,;=:@%\/]*$/u'],
            'events.*.properties' => ['sometimes', 'array', 'max:12'],
            'events.*.properties.subjectType' => ['nullable', 'string', 'max:30', 'regex:/^[a-z_]+$/'],
            'events.*.properties.subjectId' => ['nullable', 'string', 'max:64'],
            'events.*.properties.searchQuery' => ['nullable', 'string', 'max:150'],
            'events.*.properties.resultCount' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'events.*.properties.elementLabel' => ['nullable', 'string', 'max:200'],
            'events.*.properties.errorMessage' => ['nullable', 'string', 'max:1000'],
            'events.*.properties.clickCount' => ['nullable', 'integer', 'min:1', 'max:20'],
            'events.*.properties.xPercent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'events.*.properties.yPercent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'events.*.properties.viewportWidth' => ['nullable', 'integer', 'min:1', 'max:20000'],
            'events.*.properties.viewportHeight' => ['nullable', 'integer', 'min:1', 'max:20000'],
        ];
    }
}
