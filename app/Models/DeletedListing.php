<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DeletedListing extends Model
{
    protected $guarded = [];

    /** Called from Property/Project "deleting" events, so admin deletes are covered too. */
    public static function remember(Model $listing, string $reason = 'manual'): void
    {
        $title = $listing instanceof Project ? $listing->tr('name', 'en') : $listing->tr('title', 'en');
        static::updateOrCreate(
            ['type' => $listing->getMorphClass(), 'listing_id' => $listing->id],
            [
                'country_id' => $listing->country_id, 'developer_id' => $listing->developer_id,
                'city_id' => $listing->city_id, 'property_type_id' => $listing->property_type_id,
                'title' => mb_substr((string) $title, 0, 255), 'reason' => $reason,
            ],
        );
    }

    /** Where an old URL of this listing should go now: developer page → city/type list → all properties. */
    public function redirectUrl(): string
    {
        $dev = $this->developer_id ? Developer::where('id', $this->developer_id)->where('is_active', true)->first() : null;
        if ($dev) {
            return route('developer', $dev->slug);
        }
        $city = $this->city_id ? City::find($this->city_id) : null;
        $type = $this->property_type_id ? PropertyType::find($this->property_type_id) : null;

        return match (true) {
            $type && $city => route('properties.type.city', [$type->slugFor(), $city->slugFor()]),
            (bool) $city => route('city', $city->slugFor()),
            (bool) $type => route('properties.type', $type->slugFor()),
            default => route('properties'),
        };
    }
}
