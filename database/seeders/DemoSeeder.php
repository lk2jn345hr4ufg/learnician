<?php

namespace Database\Seeders;

use App\Models\City;
use App\Models\Country;
use App\Models\Developer;
use App\Models\Project;
use App\Models\Property;
use App\Models\PropertyType;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/** Local preview data only: php artisan db:seed --class=DemoSeeder */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $cy = Country::where('code', 'cyprus')->first();
        $img = fn ($i) => url('/demo/' . ($i % 8) . '.jpg');
        $apt = PropertyType::where('slug->en', 'apartments')->first();
        $villa = PropertyType::where('slug->en', 'new-build-villas')->first();
        $lim = City::where('slug->en', 'limassol')->first();
        $paf = City::where('slug->en', 'paphos-en')->first();
        $pey = City::where('slug->en', 'peyia')->first();
        $pg = Developer::where('slug', '477-property-gallery')->first();
        $pr = Developer::where('slug', '901-prospecta-development')->first();

        $homer = Project::create([
            'country_id' => $cy->id, 'developer_id' => $pg->id, 'city_id' => $lim->id, 'property_type_id' => $apt->id,
            'name' => ['en' => 'Homer Residences', 'ru' => 'Homer Residences', 'uk' => 'Homer Residences'], 'slug' => 'homer-residences',
            'description' => ['en' => '<p>A new modern residential building in Limassol city centre with three floors and 18 apartments in various layouts. The sea is about a 6-minute drive away.</p>'],
            'status' => 'published', 'sale_status' => 'on_sale', 'construction_status' => 'in_progress', 'completion_date' => '2027-06-30',
            'images' => [$img(0), $img(1), $img(2)], 'address' => 'Limassol - City centre', 'lat' => 34.6786, 'lng' => 33.0413, 'published_at' => now(),
        ]);
        $units = [
            ['Homer Residences Apartment 305', 565000, 3, 121, 3], ['Homer Residences Apartment 303', 498000, 2, 98, 3],
            ['Homer Residences Apartment 205', 455000, 2, 92, 2], ['Homer Residences Apartment 106', 389000, 1, 68, 1],
        ];
        foreach ($units as $i => [$t, $price, $beds, $area, $floor]) {
            Property::create([
                'country_id' => $cy->id, 'project_id' => $homer->id, 'developer_id' => $pg->id, 'city_id' => $lim->id, 'property_type_id' => $apt->id,
                'title' => ['en' => $t], 'slug' => Str::slug($t), 'price' => $price, 'bedrooms' => $beds, 'bathrooms' => max(1, $beds - 1),
                'area_covered' => $area, 'area_veranda' => 18, 'floor' => $floor, 'distance_to_sea' => 1500, 'status' => 'published',
                'sale_status' => $i === 2 ? 'reserved' : 'available', 'construction_status' => 'in_progress', 'completion_date' => '2027-06-30',
                'images' => [$img($i), $img($i + 1), $img($i + 2), $img($i + 3)], 'description' => $homer->description,
                'features' => ['Covered parking', 'Storage room', 'VRV air-conditioning', 'Underfloor heating provision', 'Smart home'],
                'address' => 'Limassol - City centre', 'lat' => 34.6786, 'lng' => 33.0413, 'published_at' => now()->subDays($i),
                'source_url' => 'https://cypruspropertygallery.com/sale-en/zhilaya-nedvizhimost-en/appartamenti-en/homer-residences-apartamenti-305',
            ]);
        }
        $homer->refreshAggregates();

        $villas = [
            ['The Avenue Residences — Villa 4', 890000, 4, 210, $paf], ['Tony Blue Residences — Villa 2', 720000, 3, 175, $pey],
            ['Sea View Villa in Peyia', 1250000, 5, 290, $pey], ['Coral Bay Villa 7', 640000, 3, 160, $pey],
            ['Paphos Hills Villa 1', 580000, 3, 150, $paf], ['Kissonerga Garden Villa', 495000, 3, 140, $paf],
        ];
        foreach ($villas as $i => [$t, $price, $beds, $area, $city]) {
            Property::create([
                'country_id' => $cy->id, 'developer_id' => $pr->id, 'city_id' => $city->id, 'property_type_id' => $villa->id,
                'title' => ['en' => $t, 'ru' => 'Вилла: ' . $t, 'uk' => 'Вілла: ' . $t], 'slug' => Str::slug($t), 'price' => $price,
                'bedrooms' => $beds, 'bathrooms' => $beds, 'area_covered' => $area, 'area_plot' => 450 + $i * 40,
                'status' => 'published', 'sale_status' => 'available', 'images' => [$img($i + 4), $img($i + 5)],
                'description' => ['en' => '<p>Detached villa with private pool, sea views and landscaped garden.</p>'],
                'published_at' => now()->subDays(10 + $i),
            ]);
        }
    }
}
