<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TaxpayerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'ownerType' => $this->owner_type ?? 'Individual',
            'corporateName' => $this->corporate_name,
            'lastName' => $this->last_name,
            'firstName' => $this->first_name,
            'middleName' => $this->middle_name,
            'suffix' => $this->suffix,
            'citizenship' => $this->citizenship,
            'civilStatus' => $this->civil_status,
            'displayName' => $this->display_name,
            'tin' => $this->tin,
            'address' => $this->address,
            'contact' => $this->contact,
            'email' => $this->email ?? '',
        ];
    }
}
