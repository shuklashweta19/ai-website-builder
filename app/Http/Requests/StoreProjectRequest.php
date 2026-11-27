<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $urlFields = ['instagram_url', 'facebook_url', 'google_business_url', 'website_url'];
        $updates = [];

        foreach ($urlFields as $field) {
            $value = trim((string) $this->input($field, ''));
            if ($value !== '' && ! preg_match('#^https?://#i', $value)) {
                $value = 'https://'.$value;
            }
            $updates[$field] = $value === '' ? null : $value;
        }

        $updates['business_name'] = trim((string) $this->input('business_name', ''));
        $city = trim((string) $this->input('city', ''));
        $updates['city'] = $city === '' ? null : $city;

        $pasted = trim((string) $this->input('pasted_text', ''));
        $updates['pasted_text'] = $pasted === '' ? null : $pasted;

        $this->merge($updates);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'business_name' => ['required', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:120'],
            'instagram_url' => ['nullable', 'url:http,https', 'max:2048'],
            'facebook_url' => ['nullable', 'url:http,https', 'max:2048'],
            'google_business_url' => ['nullable', 'url:http,https', 'max:2048'],
            'website_url' => ['nullable', 'url:http,https', 'max:2048'],
            'pasted_text' => ['nullable', 'string', 'max:20000'],
            'run_web_search' => ['nullable', 'boolean'],
            'files' => ['nullable', 'array', 'max:10'],
            'files.*' => ['file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'files.*.mimes' => 'Each uploaded file must be a PDF, JPG, PNG, or WEBP image.',
            'files.*.max' => 'Each uploaded file must be 10 MB or smaller.',
            'files.max' => 'You can upload up to 10 files at once.',
        ];
    }
}
