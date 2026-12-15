<?php

namespace Database\Seeders;

use App\Models\AboutSection;
use App\Services\Content\RichDocument;
use Illuminate\Database\Seeder;

/**
 * The first draft of the About page prose.
 *
 * Run once to fill the page; after that it is edited in the admin panel and
 * this seeder is only history. It does not clear the table, so running it
 * twice adds everything twice - check the admin panel before running it.
 */
class AboutSectionSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->sections() as $order => $section) {
            AboutSection::create([
                'heading'    => $section[0],
                'body'       => json_encode(RichDocument::sanitise($this->document($section[1]))),
                'sort_order' => $order + 1,
            ]);
        }
    }

    /**
     * Each section as a heading and a list of paragraphs. A paragraph given
     * as an array becomes a bulleted list.
     *
     * @return array<int, array{0: string, 1: array<int, mixed>}>
     */
    private function sections(): array
    {
        return [
            ['Who we are', [
                'gymXpass is a day-pass marketplace for gyms in India. A gym publishes what a short stay costs, a traveller books the days they are actually there, and both sides know the price before anybody walks in.',
                'Running a gym involves more than training members. Pricing a walk-in, keeping a record of who came in and when, and chasing the money afterwards all take time that nobody enjoys spending. We are building the part of that which a marketplace can carry: the booking, the payment and the record.',
                'Gym owners get a dashboard with their bookings, their check-ins and their earnings in one place, so a short stay is a row in a list rather than a conversation at the desk.',
            ]],

            ['Our story', [
                'gymXpass started with a simple problem: somebody in Rishikesh for five days should not have to pay a full month to train.',
                'Before this, the options were to skip training, to argue a daily rate in cash at the front desk, or to buy a month you will use for a week. Gyms did not enjoy it either. A walk-in with no record is awkward to price, awkward to track and impossible to plan around.',
                'So we built one place where a gym sets its own short-stay prices and a traveller pays them in advance. No membership, no joining fee, and no haggling.',
                'We are here to make a short stay at a gym an ordinary thing to book, one town at a time.',
            ]],

            ['Our mission', [
                'Our mission is to make short-term gym access simple to buy and simple to sell.',
                'For travellers, that means a real price on a real gym, paid by UPI before arriving, with a booking reference instead of a negotiation.',
                'For gym owners, it means filling days that would otherwise sit empty, with the booking and the money already handled by the time somebody turns up.',
                'We want a gym to spend less time pricing one-off visitors and more time running the gym.',
            ]],

            ['Our vision', [
                'Our vision is for a gym day pass to be as ordinary to book as a room for the night.',
                'We want somebody arriving in a town they have never trained in to find a gym, see what a few days cost and book it in a couple of minutes, wherever in India they have landed.',
                'And we want every gym on the other side of that to be a small business that gained a stream of custom it could not reach before, without changing how it runs.',
            ]],

            ['What we offer', [
                'gymXpass brings the awkward parts of a short gym stay together in one place.',
                ['Day, multi-day, weekly and monthly passes, priced by the gym itself',
                 'Payment up front by UPI, so nothing is settled at the desk',
                 'A booking reference and a QR code to check in with',
                 'A dashboard for owners: bookings, check-ins and earnings',
                 'A public listing with the gym\'s own photos, hours and prices'],
                'Every gym sets its own prices. We do not set them, mark them up at checkout, or add a booking fee at the end. The price on the card is the price paid.',
            ]],

            ['Why gymXpass', [
                'A short stay is the one thing most gyms have never had a good answer for. This is ours.',
                ['A real price, published in advance',
                 'Paid before arrival, so nothing is argued at the desk',
                 'A record of every booking, for both sides',
                 'No membership and no joining fee for the traveller',
                 'No cost to the gym for days it would not have sold'],
            ]],

            ['Who we serve', [
                'gymXpass is built for two people at once.',
                ['Travellers who train, and who are in a town for days rather than months',
                 'Gym owners who want to sell short stays without the admin that usually comes with them'],
                'Whether you run a single room with a rack or a floor with a full set of plates, listing is free and the prices stay yours.',
            ]],
        ];
    }

    /**
     * Paragraphs and lists, as the document the editor would have produced.
     *
     * @param  array<int, mixed> $parts
     * @return array<string, mixed>
     */
    private function document(array $parts): array
    {
        $content = [];

        foreach ($parts as $part) {
            if (is_array($part)) {
                $items = [];
                foreach ($part as $item) {
                    $items[] = [
                        'type'    => 'listItem',
                        'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $item]]]],
                    ];
                }

                $content[] = ['type' => 'bulletList', 'content' => $items];
                continue;
            }

            $content[] = ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $part]]];
        }

        return ['type' => 'doc', 'content' => $content];
    }
}
