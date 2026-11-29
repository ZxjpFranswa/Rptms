<?php

namespace App\Http\Requests;

use App\Constants\DocumentTypes;
use App\Services\TaxpayerVerificationService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RegisterTaxpayerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'username' => [
                'required',
                'string',
                'min:4',
                'max:50',
                'regex:/^[A-Za-z0-9._-]+$/',
                Rule::unique('users', 'username'),
            ],
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('users', 'email'),
            ],
            'password' => [
                'required',
                'string',
                'min:8',
                'confirmed',
                'regex:/^(?=.*[A-Za-z])(?=.*\d).+$/',
            ],
            'ownerType' => ['nullable', 'string', Rule::in(DocumentTypes::OWNER_TYPES)],
            'corporateName' => ['nullable', 'string', 'max:255'],
            'lastName' => ['nullable', 'string', 'max:120'],
            'firstName' => ['nullable', 'string', 'max:120'],
            'middleName' => ['nullable', 'string', 'max:120'],
            'suffix' => ['nullable', 'string', 'max:20'],
            'tin' => ['nullable', 'string', 'max:30'],
            'contact' => ['required', 'string', 'max:50'],
            'address' => ['required', 'string', 'max:500'],
            'claimedReference' => ['nullable', 'string', 'max:120'],
            'idDocumentType' => ['required', 'string', 'max:80', Rule::in(TaxpayerVerificationService::VALID_ID_TYPES)],
            'idFile' => ['required', 'file', 'max:10240', 'mimetypes:'.implode(',', DocumentTypes::MIME_TYPES)],
            'privacyConsent' => ['required', 'accepted'],
        ];
    }

    public function messages(): array
    {
        return [
            'username.regex' => 'Username may only contain letters, numbers, dots, underscores, and hyphens.',
            'password.regex' => 'Password must contain at least one letter and one number.',
            'idFile.mimetypes' => 'Valid Government ID must be a PDF, JPG, PNG, or WEBP file.',
            'idFile.max' => 'Valid Government ID file must be 10MB or smaller.',
            'privacyConsent.accepted' => 'You must accept the Data Privacy Act (RA 10173) consent to register.',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($v) {
            $ownerType = $this->input('ownerType', 'Individual') ?: 'Individual';
            if ($ownerType === 'Individual') {
                if (trim((string) $this->input('lastName', '')) === '') {
                    $v->errors()->add('lastName', 'Last name is required.');
                }
                if (trim((string) $this->input('firstName', '')) === '') {
                    $v->errors()->add('firstName', 'First name is required.');
                }
            } else {
                if (trim((string) $this->input('corporateName', '')) === '') {
                    $v->errors()->add('corporateName', 'Organization / entity name is required for non-individual accounts.');
                }
            }
        });
    }
}
