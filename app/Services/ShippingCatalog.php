<?php
declare(strict_types=1);

namespace App\Services;


final class ShippingCatalog
{
    public function endpoints(string $service): array
    {
        $catalog = json_decode(file_get_contents(public_path('catalog.json')), true, 512, JSON_THROW_ON_ERROR);
        return array_column($catalog[$service], null, 'id');
    }
}
