<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use App\Models\HotspotClient;
use App\Http\Requests\Concerns\NormalizesHotspotNetworkFields;

class UpdateHotspotClientRequest extends FormRequest
{
    use NormalizesHotspotNetworkFields;


    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        $rules = HotspotClient::$rules;

        // The quick "Edit expiry" dialog only posts expiry + status.
        $rules['name'] = 'sometimes|required';
        $rules['cable_owner'] = 'sometimes|required';
        
        return $rules;
    }
}
