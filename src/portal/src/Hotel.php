<?php
declare(strict_types=1);

namespace Portal;

/**
 * The hotel's facts, in one place: name, address, phone, email, directions link, nearby places and the room photos.
 * The footer, the booking page, the confirmation, the receipt and the home page all read from here, so changing a
 * phone number means changing one line. MA Hotel is a made-up hotel; these details are placeholders for a real one.
 */
final class Hotel
{
    public const NAME = 'MA Hotel';
    public const STREET = '88 Emerald Avenue';
    public const DISTRICT = 'Ortigas Center';
    public const CITY = 'Pasig City 1605';
    public const REGION = 'Metro Manila';
    public const PHONE = '+63 2 8555 0188';
    public const EMAIL = 'stay@mahotel.example';
    public const CHECK_IN = '2:00 PM';
    public const CHECK_OUT = '12:00 noon';

    /** One line, for a sentence or a map search. */
    public static function address(): string
    {
        return implode(', ', [self::STREET, self::DISTRICT, self::CITY, self::REGION]);
    }

    /** Two short lines, for a footer or a printed page. @return list<string> */
    public static function addressLines(): array
    {
        return [self::STREET . ', ' . self::DISTRICT, self::CITY . ', ' . self::REGION];
    }

    /** A Google Maps search for the address. No map is embedded, so no visitor data goes to Google until the link is followed. */
    public static function directionsUrl(): string
    {
        return 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode(self::address());
    }

    public static function telHref(): string
    {
        return 'tel:' . preg_replace('/[^+\d]/', '', self::PHONE);
    }

    public static function mailHref(): string
    {
        return 'mailto:' . self::EMAIL;
    }

    /**
     * Places a guest might want to reach, with rough times. Approximate by design: they do not change with traffic here.
     * @return list<array{0:string,1:string,2:string}> place, time, how
     */
    public static function nearby(): array
    {
        return [
            ['SM Megamall', '7 min', 'on foot'],
            ['Robinsons Galleria', '10 min', 'on foot'],
            ['Ortigas MRT station', '12 min', 'on foot'],
            ['Bonifacio Global City', '20 min', 'by car'],
            ['Ninoy Aquino Airport (Terminal 3)', '35 min', 'by car'],
        ];
    }

    /**
     * Photos per room type, matched to the room's wording (city view, rain shower, soaking tub). The first photo leads on cards.
     * Files are in public/assets/img/rooms: NAME.webp (1600 px wide) and NAME-800.webp (800 px wide). Sources: docs/photo-credits.md.
     * @return array<string,list<array{0:string,1:string}>> room slug => list of [file name without extension, alt text]
     */
    private const ROOMS = [
        'standard' => [
            ['standard-1', 'Queen bed beside a tall window with a view over the city'],
            ['standard-2', 'Twin beds with a sofa and a work desk'],
            ['standard-3', 'Desk lamp and a window looking over the rooftops of the city'],
            ['standard-4', 'Bathroom with a walk-in rain shower and a wood vanity'],
            ['standard-5', 'A rose gold rain shower above a shelf of toiletries'],
        ],
        'deluxe' => [
            ['deluxe-1', 'King bed and a sofa seating area in a Deluxe room'],
            ['deluxe-2', 'Work desk and armchair beside a tall window over the river and the city'],
            ['deluxe-3', 'Tall windows looking across the city skyline'],
            ['deluxe-4', 'Breakfast tray with juice, a baguette and jam on white sheets'],
            ['deluxe-5', 'Bathroom with a glass shower and a black stone vanity'],
        ],
        'suite' => [
            ['suite-1', 'Living room with a dining table, and the bedroom through the open door'],
            ['suite-2', 'Living room with a sofa, armchairs and tall windows over the city'],
            ['suite-3', 'Dining table for four beside the sofa and the television'],
            ['suite-4', 'Bedroom with a king bed and a window onto the city'],
            ['suite-5', 'Soaking tub and a double vanity beside a city window'],
            ['suite-6', 'A breakfast spread of waffles, eggs, fruit and juice'],
        ],
    ];

    /** @return list<array{src:string,small:string,alt:string}> */
    public static function gallery(string $slug): array
    {
        return array_map(fn (array $p) => ['src' => '/assets/img/rooms/' . $p[0] . '.webp', 'small' => '/assets/img/rooms/' . $p[0] . '-800.webp', 'alt' => $p[1]], self::ROOMS[$slug] ?? []);
    }

    /** The front desk and lobby photos, for the sign-in panel and the home page. @return list<array{src:string,small:string,alt:string}> */
    public static function lobby(): array
    {
        return [
            ['src' => '/assets/img/rooms/lobby-1.webp', 'small' => '/assets/img/rooms/lobby-1-800.webp', 'alt' => 'The front desk in the lobby'],
            ['src' => '/assets/img/rooms/lobby-2.webp', 'small' => '/assets/img/rooms/lobby-2-800.webp', 'alt' => 'The lobby, with a long stone front desk and plants'],
        ];
    }
}
