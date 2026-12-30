<?php

declare(strict_types=1);

namespace App\Game;

/** Every number that shapes the game. Tune the balance here. */
final class Rules
{
    /** Length in days => what differs. rankScale multiplies the scores needed for each rank. */
    public const array PLANS = [
        30 => ['name' => 'Quick run', 'text' => 'You keep the one-bedroom apartment.', 'property' => false, 'rankScale' => 1],
        90 => ['name' => 'Long haul', 'text' => 'Time to move up, all the way to the penthouse.', 'property' => true, 'rankScale' => 2],
    ];

    public const float INTEREST = 0.05;

    public const string HOME = 'gb';

    public const int CASH = 2000;

    public const int DEBT = 5000;

    public const int BAGS = 40;

    public const int BORROW_LIMIT = 15000;

    public const int PAPERS_COST = 8000;

    /**
     * One unit of luggage is a pack of 15, so base = 15 x a rough street price in dollars:
     * 3, 5, 12, 15, 20, 22, 60 and 100. heat: how much each pack sold draws attention.
     */
    public const array GOODS = [
        'tramadol' => ['name' => 'Tramadol', 'unit' => '15 pills', 'base' => 45, 'heat' => 0.05],
        'fentanyl' => ['name' => 'Fentanyl patch', 'unit' => '15 patches', 'base' => 75, 'heat' => 0.08],
        'heroin' => ['name' => 'Heroin', 'unit' => '15 bags', 'base' => 180, 'heat' => 0.12],
        'percocet' => ['name' => 'Percocet', 'unit' => '15 pills', 'base' => 225, 'heat' => 0.1],
        'amph' => ['name' => 'Amphetamine', 'unit' => '15 g', 'base' => 300, 'heat' => 0.12],
        'oxy' => ['name' => 'Oxycodone', 'unit' => '15 pills', 'base' => 330, 'heat' => 0.12],
        'meth' => ['name' => 'Methamphetamine', 'unit' => '15 g', 'base' => 900, 'heat' => 0.18],
        'cocaine' => ['name' => 'Cocaine', 'unit' => '15 g', 'base' => 1500, 'heat' => 0.22],
    ];

    /**
     * Only geography is fixed. What is cheap or dear in a country, and which contact
     * works there, is dealt at random for every run.
     */
    public const array PLACES = [
        'gb' => ['name' => 'United Kingdom', 'city' => 'London', 'region' => 'europe', 'lat' => 51.5, 'lon' => -0.1],
        'fr' => ['name' => 'France', 'city' => 'Paris', 'region' => 'europe', 'lat' => 48.9, 'lon' => 2.4],
        'es' => ['name' => 'Spain', 'city' => 'Madrid', 'region' => 'europe', 'lat' => 40.4, 'lon' => -3.7],
        'it' => ['name' => 'Italy', 'city' => 'Rome', 'region' => 'europe', 'lat' => 41.9, 'lon' => 12.5],
        'de' => ['name' => 'Germany', 'city' => 'Berlin', 'region' => 'europe', 'lat' => 52.5, 'lon' => 13.4],
        'nl' => ['name' => 'Netherlands', 'city' => 'Amsterdam', 'region' => 'europe', 'lat' => 52.4, 'lon' => 4.9],
        'ch' => ['name' => 'Switzerland', 'city' => 'Zurich', 'region' => 'europe', 'lat' => 47.4, 'lon' => 8.5],
        'gr' => ['name' => 'Greece', 'city' => 'Athens', 'region' => 'europe', 'lat' => 38.0, 'lon' => 23.7],
        'tr' => ['name' => 'Türkiye', 'city' => 'Istanbul', 'region' => 'europe', 'lat' => 41.0, 'lon' => 29.0],
        'no' => ['name' => 'Norway', 'city' => 'Oslo', 'region' => 'europe', 'lat' => 59.9, 'lon' => 10.8],
        'se' => ['name' => 'Sweden', 'city' => 'Stockholm', 'region' => 'europe', 'lat' => 59.3, 'lon' => 18.1],
        'ua' => ['name' => 'Ukraine', 'city' => 'Kyiv', 'region' => 'europe', 'lat' => 50.5, 'lon' => 30.5],
        'ro' => ['name' => 'Romania', 'city' => 'Bucharest', 'region' => 'europe', 'lat' => 44.4, 'lon' => 26.1],
        'ma' => ['name' => 'Morocco', 'city' => 'Casablanca', 'region' => 'africa', 'lat' => 33.6, 'lon' => -7.6],
        'eg' => ['name' => 'Egypt', 'city' => 'Cairo', 'region' => 'africa', 'lat' => 30.0, 'lon' => 31.2],
        'ly' => ['name' => 'Libya', 'city' => 'Tripoli', 'region' => 'africa', 'lat' => 32.9, 'lon' => 13.2],
        'ng' => ['name' => 'Nigeria', 'city' => 'Lagos', 'region' => 'africa', 'lat' => 6.5, 'lon' => 3.4],
        'ke' => ['name' => 'Kenya', 'city' => 'Nairobi', 'region' => 'africa', 'lat' => -1.3, 'lon' => 36.8],
        'za' => ['name' => 'South Africa', 'city' => 'Cape Town', 'region' => 'africa', 'lat' => -33.9, 'lon' => 18.4],
        'ae' => ['name' => 'United Arab Emirates', 'city' => 'Dubai', 'region' => 'africa', 'lat' => 25.2, 'lon' => 55.3],
        'in' => ['name' => 'India', 'city' => 'Delhi', 'region' => 'asia', 'lat' => 28.6, 'lon' => 77.2],
        'th' => ['name' => 'Thailand', 'city' => 'Bangkok', 'region' => 'asia', 'lat' => 13.8, 'lon' => 100.5],
        'vn' => ['name' => 'Vietnam', 'city' => 'Hanoi', 'region' => 'asia', 'lat' => 21.0, 'lon' => 105.8],
        'id' => ['name' => 'Indonesia', 'city' => 'Jakarta', 'region' => 'asia', 'lat' => -6.2, 'lon' => 106.8],
        'cn' => ['name' => 'China', 'city' => 'Beijing', 'region' => 'asia', 'lat' => 39.9, 'lon' => 116.4],
        'kr' => ['name' => 'South Korea', 'city' => 'Seoul', 'region' => 'asia', 'lat' => 37.6, 'lon' => 127.0],
        'jp' => ['name' => 'Japan', 'city' => 'Tokyo', 'region' => 'asia', 'lat' => 35.7, 'lon' => 139.7],
        'au' => ['name' => 'Australia', 'city' => 'Sydney', 'region' => 'asia', 'lat' => -33.9, 'lon' => 151.2],
        'nz' => ['name' => 'New Zealand', 'city' => 'Auckland', 'region' => 'asia', 'lat' => -36.8, 'lon' => 174.8],
        'us' => ['name' => 'United States', 'city' => 'New York', 'region' => 'americas', 'lat' => 40.7, 'lon' => -74.0],
        'ca' => ['name' => 'Canada', 'city' => 'Toronto', 'region' => 'americas', 'lat' => 43.7, 'lon' => -79.4],
        'mx' => ['name' => 'Mexico', 'city' => 'Mexico City', 'region' => 'americas', 'lat' => 19.4, 'lon' => -99.1],
        'co' => ['name' => 'Colombia', 'city' => 'Bogotá', 'region' => 'americas', 'lat' => 4.7, 'lon' => -74.1],
        'br' => ['name' => 'Brazil', 'city' => 'Rio de Janeiro', 'region' => 'americas', 'lat' => -22.9, 'lon' => -43.2],
        'ar' => ['name' => 'Argentina', 'city' => 'Buenos Aires', 'region' => 'americas', 'lat' => -34.6, 'lon' => -58.4],
    ];

    /** Contact => how many countries they work in. The lender is always at home too. */
    public const array CREW = ['lender' => 4, 'bags' => 5, 'papers' => 3, 'fixer' => 5];

    public const float CHEAP = 0.75;

    public const float DEAR = 1.25;

    /** fare = flat + perKm * distance */
    public const array FLIGHTS = [
        'fly' => ['name' => 'Scheduled flight', 'flat' => 50, 'perKm' => 0.05, 'risk' => 1.0],
        'charter' => ['name' => 'Private charter', 'flat' => 1200, 'perKm' => 0.45, 'risk' => 0.25],
    ];

    /** Flights longer than this take two days */
    public const int LONG_HAUL_KM = 8000;

    /** Luggage space => cost */
    public const array LUGGAGE = [70 => 2500, 110 => 12000, 160 => 45000];

    /** Where you live. hide: heat lost by lying low there for a day. Moving up costs the difference; getting out of a 90-day run pays its full price, any other ending RESALE of it. */
    public const array HOMES = [
        1 => ['name' => 'One-bedroom apartment', 'text' => 'Damp walls, a mattress and a bucket. It locks, mostly.', 'stash' => 40, 'hide' => 20, 'price' => 0],
        2 => ['name' => 'Two-bedroom apartment', 'text' => 'Working heating and a sofa nobody died on.', 'stash' => 100, 'hide' => 25, 'price' => 15000],
        3 => ['name' => 'Three-bedroom apartment', 'text' => 'Oak floors, good light and very discreet neighbours.', 'stash' => 220, 'hide' => 30, 'price' => 60000],
        4 => ['name' => 'Four-bedroom penthouse suite', 'text' => 'The top floor. The whole city is your night light.', 'stash' => 500, 'hide' => 40, 'price' => 250000],
    ];

    public const float RESALE = 0.75;

    /** Odds of surviving a fight: this, plus armor, plus the gun you carry */
    public const float FIGHT = 0.25;

    public const array ARMOR = ['name' => 'Body armor', 'price' => 3000, 'odds' => 0.3];

    /** Weakest first. Sold in the home country only. */
    public const array GUNS = [
        'colt' => ['name' => 'Colt 1903', 'calibre' => '.32 ACP', 'price' => 900, 'odds' => 0.1],
        'revolver' => ['name' => 'S&W Revolver', 'calibre' => '.38', 'price' => 2500, 'odds' => 0.2],
        'staccato' => ['name' => 'Staccato HD Optics', 'calibre' => '9mm', 'price' => 6000, 'odds' => 0.3],
    ];

    /** Chance per trip while you carry drugs or a gun. Heat adds POLICE_HEAT per point. */
    public const float POLICE = 0.06;

    public const float POLICE_HEAT = 0.002;

    public const float RIVAL = 0.04;

    /** A courier costs this plus a scheduled ticket, and reports prices daily for STAY days */
    public const int COURIER_FEE = 200;

    public const int COURIER_STAY = 3;

    public const int COURIERS = 5;

    /** Paying off the debt without visiting the lender costs this many times the debt */
    public const int WIRE = 2;

    /** Best first: [lowest score, name, text] */
    public const array RANKS = [
        [1000000, 'Untouchable', 'Your own runway, your own island, no forwarding address.'],
        [400000, 'First class for life', 'You turn left at the aircraft door and never look back.'],
        [100000, 'Frequent flyer', 'Enough put away to stop checking over your shoulder.'],
        [20000, 'Business class', 'A new name, a fresh start and decent legroom.'],
        [0, 'Middle seat', 'You got out even. Plenty never do.'],
        [PHP_INT_MIN, 'Grounded', 'Mother Quill has cancelled your passport and your credit.'],
    ];

    public const array JAILED = ['Permanently detained', 'Three strikes. The only departures board you see now is on television.'];

    public const array KILLED = ['Dead on arrival', 'You lost the fight. What you carried is gone; only your home and stash count.'];

    public static function distance(string $from, string $to): int
    {
        [$a, $b] = [self::PLACES[$from], self::PLACES[$to]];
        $h = sin(deg2rad($b['lat'] - $a['lat']) / 2) ** 2
            + cos(deg2rad($a['lat'])) * cos(deg2rad($b['lat'])) * sin(deg2rad($b['lon'] - $a['lon']) / 2) ** 2;

        return (int) round(2 * 6371 * asin(min(1, sqrt($h))));
    }

    /** The fixed facts the browser needs to draw the board */
    public static function forBrowser(): array
    {
        $list = fn (array $items, array $keys) => array_map(
            fn (string $id, array $item) => ['id' => $id] + array_intersect_key($item, array_flip($keys)),
            array_keys($items), $items,
        );

        return [
            'plans' => array_map(fn (int $days, array $p) => ['days' => $days, 'name' => $p['name'], 'text' => $p['text'], 'property' => $p['property']], array_keys(self::PLANS), self::PLANS),
            'homes' => array_values(self::HOMES),
            'resale' => self::RESALE,
            'guns' => $list(self::GUNS, ['name', 'calibre', 'price', 'odds']),
            'armor' => self::ARMOR,
            'courier' => ['fee' => self::COURIER_FEE, 'stay' => self::COURIER_STAY, 'max' => self::COURIERS],
            'papersCost' => self::PAPERS_COST,
            'goods' => $list(self::GOODS, ['name', 'unit', 'base', 'heat']),
            'places' => $list(self::PLACES, ['name', 'city', 'region']),
            'flights' => $list(self::FLIGHTS, ['name']),
        ];
    }
}
