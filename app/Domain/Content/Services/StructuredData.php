<?php

namespace App\Domain\Content\Services;

use App\Domain\Locations\Models\Location;

/** JSON-LD generat din aceleași date afișate vizibil. Nimic inventat: câmpurile lipsă sau nevalidate se omit. */
class StructuredData
{
    public static function organization(array $org): array
    {
        return array_filter([
            '@context' => 'https://schema.org', '@type' => 'Organization', '@id' => url('/').'#organizatie',
            'name' => $org['name'], 'legalName' => $org['legal_name'] ?: null, 'url' => url('/'),
            'email' => $org['email'] ?: null, 'telephone' => $org['phone'] ?: null,
            'sameAs' => array_values(array_filter([$org['facebook'], $org['instagram'], $org['tiktok']])) ?: null,
        ]);
    }

    public static function website(array $org): array
    {
        return ['@context' => 'https://schema.org', '@type' => 'WebSite', '@id' => url('/').'#site', 'url' => url('/'), 'name' => $org['name'], 'inLanguage' => 'ro',
            'publisher' => ['@id' => url('/').'#organizatie']];
    }

    /** Doar pentru puncte validate: publicate și cu activitate comercială confirmată. */
    public static function shop(Location $l): ?array
    {
        if ($l->public_status !== 'publicat' || $l->commercial_status !== 'activ') {
            return null;
        }
        $days = [1 => 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
        $hours = $l->schedule_confirmed ? $l->hours->where('closed', false)->filter(fn ($h) => $h->opens && $h->closes)->map(fn ($h) => [
            '@type' => 'OpeningHoursSpecification', 'dayOfWeek' => 'https://schema.org/'.$days[$h->weekday], 'opens' => substr($h->opens, 0, 5), 'closes' => substr($h->closes, 0, 5),
        ])->values()->all() : [];

        return array_filter([
            '@context' => 'https://schema.org', '@type' => 'IceCreamShop', '@id' => url('/locatii/'.$l->slug).'#punct',
            'name' => 'Gelateria da Michele — '.$l->name, 'url' => url('/locatii/'.$l->slug), 'parentOrganization' => ['@id' => url('/').'#organizatie'],
            'address' => $l->address ? ['@type' => 'PostalAddress', 'streetAddress' => $l->address, 'addressLocality' => $l->city, 'addressCountry' => 'RO'] : null,
            'geo' => $l->coordinates_verified && $l->latitude ? ['@type' => 'GeoCoordinates', 'latitude' => (float) $l->latitude, 'longitude' => (float) $l->longitude] : null,
            'telephone' => $l->phone ?: null, 'email' => $l->email ?: null, 'hasMap' => $l->maps_url ?: null,
            'openingHoursSpecification' => $hours ?: null,
            'image' => $l->media->map(fn ($m) => MediaService::url($m->path))->all() ?: null,
        ]);
    }

    public static function breadcrumbs(array $crumbs): ?array
    {
        if (! $crumbs) {
            return null;
        }
        $items = [['@type' => 'ListItem', 'position' => 1, 'name' => 'Acasă', 'item' => url('/')]];
        foreach ($crumbs as $i => [$name, $path]) {
            $items[] = ['@type' => 'ListItem', 'position' => $i + 2, 'name' => $name, 'item' => url($path)];
        }

        return ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $items];
    }

    /** Întrebări frecvente: numai perechile afișate efectiv în pagină. */
    public static function faq(array $items): ?array
    {
        $items = array_values(array_filter($items, fn ($q) => ! empty($q['q']) && ! empty($q['a'])));
        if (! $items) {
            return null;
        }

        return ['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => array_map(fn ($q) => [
            '@type' => 'Question', 'name' => $q['q'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $q['a']],
        ], $items)];
    }
}
