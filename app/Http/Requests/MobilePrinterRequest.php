<?php

namespace App\Http\Requests;

use App\Enums\PrinterConnection;
use App\Models\MobileDevice;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The printer an operator chose in the phone app: one of the active printers of the phone's booth.
 */
class MobilePrinterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var MobileDevice $device */
        $device = $this->attributes->get('mobileDevice');

        return [
            'printer_id' => [
                'nullable',
                'integer',
                Rule::exists('printers', 'id')->where('booth_id', $device->booth_id)->where('is_active', true),
            ],
            'connection' => ['nullable', Rule::enum(PrinterConnection::class)],
            'base' => ['nullable', 'date_format:Y-m-d H:i:s'],
        ];
    }
}
