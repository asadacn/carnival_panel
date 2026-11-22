<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use App\Models\HotspotClient;
use App\Http\Requests\Concerns\NormalizesHotspotNetworkFields;

class CreateHotspotClientRequest extends FormRequest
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
        return HotspotClient::$rules;
    }
}
