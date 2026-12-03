<?php

return [
    'user_agent' => env('SCRAPER_USER_AGENT', 'LearnicianBot/1.0 (+https://learnician.com)'),
    'delay_ms' => (int) env('SCRAPER_DELAY_MS', 1500),        // pause between requests to the same site
    'timeout' => (int) env('SCRAPER_TIMEOUT', 30),
    'max_pages_per_run' => (int) env('SCRAPER_MAX_PAGES_PER_RUN', 300),
    'respect_robots' => (bool) env('SCRAPER_RESPECT_ROBOTS', true),

    // Safety net: if a run finds far fewer URLs than last time, the site probably changed layout
    // or is down — then nothing is marked as "gone".
    'min_found_ratio' => 0.5,

    // Fields the scraper can fill, with the column they map to on Property / Project.
    'fields' => [
        'title', 'description', 'price', 'currency', 'bedrooms', 'bathrooms', 'area_covered',
        'area_veranda', 'area_plot', 'floor', 'city', 'address', 'type', 'images', 'sale_status',
        'construction_status', 'completion_date', 'lat', 'lng', 'project', 'features', 'distance_to_sea',
        'units_total', 'nearby', 'bedrooms_max',
    ],
];
