<?php

namespace App\Http\Requests\GeneralHouse;

use App\Support\GeneralHouse\GhCatalogAccess;
use App\Support\GeneralHouse\GhCustomerType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreGhOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return GhCatalogAccess::mayOperate($this->user());
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'customer_id' => ['nullable', 'integer', 'exists:gh_customers,id', 'required_without:new_customer.name_ar'],
            'new_customer' => ['nullable', 'array'],
            'new_customer.type' => ['required_with:new_customer.name_ar', Rule::in([GhCustomerType::B2C])],
            'new_customer.name_ar' => ['required_without:customer_id', 'nullable', 'string', 'max:150'],
            'new_customer.name_en' => ['nullable', 'string', 'max:150'],
            'new_customer.phone' => ['nullable', 'string', 'max:40'],
            'new_customer.email' => ['nullable', 'email', 'max:190'],

            'address_id' => ['nullable', 'integer', 'exists:gh_customer_addresses,id', 'required_without_all:new_address.label,new_address.full_address'],
            'new_address' => ['nullable', 'array'],
            'new_address.zone_id' => ['required_with:new_address.label', 'nullable', 'integer', 'exists:gh_zones,id'],
            'new_address.label' => ['required_without:address_id', 'nullable', 'string', 'max:80'],
            'new_address.full_address' => ['required_without:address_id', 'nullable', 'string', 'max:500'],
            'new_address.building' => ['nullable', 'string', 'max:120'],
            'new_address.street' => ['nullable', 'string', 'max:190'],
            'new_address.area' => ['nullable', 'string', 'max:120'],
            'new_address.directions' => ['nullable', 'string', 'max:500'],
            'new_address.is_default' => ['nullable', 'boolean'],
            'new_address.latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:new_address.longitude'],
            'new_address.longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:new_address.latitude'],

            // Booking-time lines are optional — garments are recorded at pickup.
            'lines' => ['nullable', 'array'],
            'lines.*.offering_id' => ['required', 'integer', 'exists:gh_product_offerings,id'],
            'lines.*.quantity' => ['required', 'integer', 'min:1', 'max:9999'],
            // Reject client price overrides — never accepted.
            'lines.*.unit_price' => ['prohibited'],
            'lines.*.unit_price_estimate' => ['prohibited'],

            'scheduled_pickup_at' => ['nullable', 'required_without_all:pickup_date,pickup_window_start', 'date'],
            'pickup_date' => ['nullable', 'required_without:scheduled_pickup_at', 'date_format:Y-m-d'],
            'pickup_window_start' => ['nullable', 'required_without:scheduled_pickup_at', 'date_format:H:i'],
            'pickup_window_end' => ['nullable', 'date_format:H:i'],
            // Delivery date+time are mandatory on create (combined or split fields).
            'scheduled_delivery_at' => ['nullable', 'required_without_all:scheduled_delivery_date,scheduled_delivery_time', 'date'],
            'scheduled_delivery_date' => ['nullable', 'required_without:scheduled_delivery_at', 'required_with:scheduled_delivery_time', 'date_format:Y-m-d'],
            'scheduled_delivery_time' => ['nullable', 'required_without:scheduled_delivery_at', 'required_with:scheduled_delivery_date', 'date_format:H:i'],
            'pickup_driver_id' => ['required', 'integer', 'exists:users,id'],
            'delivery_driver_id' => ['nullable', 'integer', 'exists:users,id'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'scheduling_notes' => ['nullable', 'string', 'max:2000'],
            'status' => ['prohibited'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        $msg = __('gh.errors.delivery_schedule_required_on_create');

        return [
            'scheduled_delivery_at.required_without_all' => $msg,
            'scheduled_delivery_date.required_without' => $msg,
            'scheduled_delivery_date.required_with' => $msg,
            'scheduled_delivery_time.required_without' => $msg,
            'scheduled_delivery_time.required_with' => $msg,
        ];
    }

    protected function prepareForValidation(): void
    {
        $newAddress = $this->input('new_address');
        if (is_array($newAddress)) {
            if (array_key_exists('is_default', $newAddress) || $this->has('new_address.is_default')) {
                $newAddress['is_default'] = $this->boolean('new_address.is_default');
            }
            foreach (['latitude', 'longitude'] as $coord) {
                if (array_key_exists($coord, $newAddress) && ($newAddress[$coord] === '' || $newAddress[$coord] === null)) {
                    $newAddress[$coord] = null;
                }
            }
            $this->merge(['new_address' => $newAddress]);
        }

        $scheduled = trim((string) $this->input('scheduled_pickup_at', ''));
        if ($scheduled !== '') {
            $scheduled = str_replace('T', ' ', $scheduled);
            if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}/', $scheduled)) {
                $this->merge(['scheduled_pickup_at' => substr($scheduled, 0, 16)]);
            }
        }

        $deliveryAt = trim((string) $this->input('scheduled_delivery_at', ''));
        if ($deliveryAt !== '') {
            $deliveryAt = str_replace('T', ' ', $deliveryAt);
            if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}/', $deliveryAt)) {
                $this->merge(['scheduled_delivery_at' => substr($deliveryAt, 0, 16)]);
            }
        }

        foreach (['pickup_window_start', 'pickup_window_end', 'scheduled_delivery_time'] as $timeField) {
            $raw = (string) $this->input($timeField, '');
            if (preg_match('/^\d{2}:\d{2}:\d{2}$/', $raw)) {
                $this->merge([$timeField => substr($raw, 0, 5)]);
            }
        }

        // Drop empty line rows from the form.
        $lines = $this->input('lines', []);
        if (is_array($lines)) {
            $filtered = [];
            foreach ($lines as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $oid = (int) ($row['offering_id'] ?? 0);
                $qty = (int) ($row['quantity'] ?? 0);
                if ($oid > 0 && $qty > 0) {
                    $filtered[] = [
                        'offering_id' => $oid,
                        'quantity' => $qty,
                    ];
                }
            }
            $this->merge(['lines' => $filtered]);
        }
    }
}
