<?php

declare(strict_types=1);

namespace App\Tests\App\Controller;

use App\Entity\Goshuincho;
use App\Entity\GoshuinchoPhoto;
use App\Entity\User;
use App\Repository\GoshuinRepository;
use App\Repository\GoshuinchoRepository;
use App\Tests\AppTestCase;
use Symfony\Component\DomCrawler\Crawler;
use App\Tests\Factory\CityFactory;
use App\Tests\Factory\GoshuinFactory;
use App\Tests\Factory\GoshuinchoFactory;
use App\Tests\Factory\LocationFactory;
use App\Tests\Factory\PrefectureFactory;
use App\Tests\Factory\UserFactory;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class GoshuinchoTest extends AppTestCase
{
    use Factories;
    use ResetDatabase;

    public function test_a_title_alone_creates_one(): void
    {
        $this->client->loginUser(UserFactory::createOne());
        $this->client->request(Request::METHOD_GET, '/goshuincho/add');

        $this->client->submitForm('goshuincho_submit', ['goshuincho[title]' => 'Kyoto 2024']);

        $this->assertResponseRedirects();
        $created = $this->repository()->findOneBy(['title' => 'Kyoto 2024']);
        $this->assertNotNull($created, 'A title alone was not enough.');
        $this->assertNull($created->getPurchasedAt());
        $this->assertNull($created->getPrice());
        $this->assertNull($created->getDescription());
    }

    public function test_the_optional_fields_are_kept_when_given(): void
    {
        $this->client->loginUser(UserFactory::createOne());
        $this->client->request(Request::METHOD_GET, '/goshuincho/add');

        $this->client->submitForm('goshuincho_submit', [
            'goshuincho[title]' => 'Nara',
            'goshuincho[purchasedAt]' => '2024-04-12',
            'goshuincho[price]' => '1500',
            'goshuincho[description]' => 'Bought at the temple gate.',
        ]);

        $this->assertResponseRedirects();
        $created = $this->repository()->findOneBy(['title' => 'Nara']);
        $this->assertSame('2024-04-12', $created->getPurchasedAt()->format('Y-m-d'));
        $this->assertSame(1500, $created->getPrice());
        $this->assertSame('JPY', $created->getCurrency());
        $this->assertSame('Bought at the temple gate.', $created->getDescription());
    }

    public function test_the_place_of_purchase_is_recorded_and_shown(): void
    {
        $this->client->loginUser(UserFactory::createOne());
        $location = LocationFactory::createOne(['romanizedName' => 'Kiyomizu-dera', 'kanjiName' => '清水寺']);
        $locationId = $location->getId();
        $this->client->request(Request::METHOD_GET, '/goshuincho/add');

        $this->client->submitForm('goshuincho_submit', [
            'goshuincho[title]' => 'Kyoto',
            'goshuincho[boughtAt]' => $locationId,
        ]);

        $this->assertResponseRedirects();
        $created = $this->repository()->findOneBy(['title' => 'Kyoto']);
        $this->assertNotNull($created->getBoughtAt(), 'The place of purchase was not recorded.');
        $this->assertSame($locationId, $created->getBoughtAt()->getId());

        $crawler = $this->client->followRedirect();
        $this->assertStringContainsString('Kiyomizu-dera', $crawler->filter('main dl')->text(), 'The place of purchase is not shown.');
        $this->assertCount(1, $crawler->filter('main dl a[href="/location/'.$location->getId().'"]'), 'The place of purchase does not lead to its page.');
    }

    public function test_the_place_of_purchase_stays_optional(): void
    {
        $this->client->loginUser(UserFactory::createOne());
        $this->client->request(Request::METHOD_GET, '/goshuincho/add');

        $this->client->submitForm('goshuincho_submit', ['goshuincho[title]' => 'Nowhere in particular']);

        $this->assertResponseRedirects();
        $this->assertNull($this->repository()->findOneBy(['title' => 'Nowhere in particular'])->getBoughtAt());
    }

    public function test_a_created_goshuincho_belongs_to_the_signed_in_user(): void
    {
        $user = UserFactory::createOne();
        $userId = $user->getId();
        $this->client->loginUser($user);
        $this->client->request(Request::METHOD_GET, '/goshuincho/add');

        $this->client->submitForm('goshuincho_submit', ['goshuincho[title]' => 'Unowned on submit']);

        $created = $this->repository()->findOneBy(['title' => 'Unowned on submit']);
        $this->assertNotNull($created->getOwner(), 'The created goshuincho has no owner.');
        $this->assertSame($userId, $created->getOwner()->getId());
    }

    public function test_two_users_may_name_a_goshuincho_the_same_thing(): void
    {
        $first = UserFactory::createOne();
        $secondId = UserFactory::createOne()->getId();

        $this->client->loginUser($first);
        $this->client->request(Request::METHOD_GET, '/goshuincho/add');
        $this->client->submitForm('goshuincho_submit', ['goshuincho[title]' => 'Kumano Kodo']);
        $this->assertResponseRedirects();

        $this->client->loginUser($this->unfiltered()->getRepository(User::class)->find($secondId));
        $this->client->request(Request::METHOD_GET, '/goshuincho/add');
        $this->client->submitForm('goshuincho_submit', ['goshuincho[title]' => 'Kumano Kodo']);
        $this->assertResponseRedirects();

        $ids = array_map(
            static fn (Goshuincho $goshuincho): string => $goshuincho->getId(),
            $this->ignoringOwnership(),
        );

        $this->assertCount(2, $ids);
        $this->assertNotSame($ids[0], $ids[1], 'Two owners naming a goshuincho the same thing shared one row.');
    }

    public function test_one_user_may_name_two_goshuincho_the_same_thing(): void
    {
        $this->client->loginUser(UserFactory::createOne());

        foreach ([1, 2] as $ignored) {
            $this->client->request(Request::METHOD_GET, '/goshuincho/add');
            $this->client->submitForm('goshuincho_submit', ['goshuincho[title]' => 'Ise']);
            $this->assertResponseRedirects();
        }

        $ids = array_map(
            static fn (Goshuincho $goshuincho): string => $goshuincho->getId(),
            $this->ignoringOwnership(),
        );

        $this->assertCount(2, $ids);
        $this->assertNotSame($ids[0], $ids[1], 'One owner ended up with a single row for two goshuincho.');
    }

    public function test_a_goshuincho_holding_no_goshuin_says_so(): void
    {
        $user = UserFactory::createOne();
        $goshuincho = GoshuinchoFactory::createOne(['owner' => $user, 'title' => 'Nothing in it']);
        $this->client->loginUser($user);

        $crawler = $this->client->request(Request::METHOD_GET, '/goshuincho/'.$goshuincho->getId());

        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('No goshuin yet', $crawler->filter('main')->text(), 'The empty state did not state itself.');
    }

    public function test_a_recorded_price_is_read_back_formatted(): void
    {
        $user = UserFactory::createOne();
        $goshuincho = GoshuinchoFactory::createOne(['owner' => $user, 'price' => 1500, 'currency' => 'JPY']);
        $this->client->loginUser($user);

        $crawler = $this->client->request(Request::METHOD_GET, '/goshuincho/'.$goshuincho->getId());

        $this->assertStringContainsString('1,500', $crawler->filter('main')->text(), 'The price was not read back in minor units of yen.');
    }

    public function test_every_stored_field_can_be_changed(): void
    {
        $user = UserFactory::createOne();
        $goshuincho = GoshuinchoFactory::createOne(['owner' => $user, 'title' => 'Before']);
        $id = $goshuincho->getId();
        $this->client->loginUser($user);
        $this->client->request(Request::METHOD_GET, '/goshuincho/'.$id.'/edit');

        $this->client->submitForm('goshuincho_submit', [
            'goshuincho[title]' => 'After',
            'goshuincho[purchasedAt]' => '2023-11-03',
            'goshuincho[price]' => '900',
            'goshuincho[description]' => 'Rebound.',
        ]);

        $this->assertResponseRedirects();
        $stored = $this->repository()->findOneBy(['title' => 'After']);
        $this->assertNotNull($stored);
        $this->assertSame('2023-11-03', $stored->getPurchasedAt()->format('Y-m-d'));
        $this->assertSame(900, $stored->getPrice());
        $this->assertSame('Rebound.', $stored->getDescription());
    }

    public function test_deletion_goes_through_a_posted_form(): void
    {
        $user = UserFactory::createOne();
        $goshuincho = GoshuinchoFactory::createOne(['owner' => $user]);
        $id = $goshuincho->getId();
        $this->client->loginUser($user);

        $crawler = $this->client->request(Request::METHOD_GET, '/goshuincho/'.$id.'/delete');
        $this->assertCount(1, $crawler->filter('form[method="post"]'));
        $this->assertCount(1, $crawler->filter('form input[name$="[_token]"]'), 'The delete form carries no CSRF token.');

        $this->client->submitForm('delete_submit');

        $this->assertResponseRedirects();
        $this->assertNull($this->repository()->find($id), 'The Goshuincho survived its deletion.');
    }

    public function test_another_users_goshuincho_is_not_found(): void
    {
        $theirs = GoshuinchoFactory::createOne();
        $id = $theirs->getId();
        $this->client->loginUser(UserFactory::createOne());

        foreach (['', '/edit', '/delete'] as $suffix) {
            $this->client->request(Request::METHOD_GET, '/goshuincho/'.$id.$suffix);
            $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND, sprintf('%s exposed a foreign goshuincho.', $suffix ?: '/show'));
        }
    }

    public function test_a_hue_is_assigned_without_being_asked_for(): void
    {
        $this->client->loginUser(UserFactory::createOne());
        $crawler = $this->client->request(Request::METHOD_GET, '/goshuincho/add');
        $this->assertCount(0, $crawler->filter('#goshuincho_hue'), 'Creation asked for a colour.');

        $this->client->submitForm('goshuincho_submit', ['goshuincho[title]' => 'Coloured on its own']);

        $created = $this->repository()->findOneBy(['title' => 'Coloured on its own']);
        $this->assertNotNull($created->getHue(), 'No hue was assigned.');
        $this->assertGreaterThanOrEqual(0, $created->getHue());
        $this->assertLessThanOrEqual(360, $created->getHue());
    }

    public function test_changing_one_hue_changes_no_other(): void
    {
        $user = UserFactory::createOne();
        $mine = GoshuinchoFactory::createOne(['owner' => $user, 'title' => 'Mine', 'hue' => 10]);
        $other = GoshuinchoFactory::createOne(['owner' => $user, 'title' => 'Other', 'hue' => 200]);
        $mineId = $mine->getId();
        $otherId = $other->getId();
        $this->client->loginUser($user);

        $this->client->request(Request::METHOD_GET, '/goshuincho/'.$mineId.'/edit');
        $this->client->submitForm('goshuincho_submit', [
            'goshuincho[title]' => 'Mine',
            'goshuincho[hue]' => '300',
        ]);

        $this->assertResponseRedirects();
        $this->assertSame(300, $this->repository()->find($mineId)->getHue());
        $this->assertSame(200, $this->repository()->find($otherId)->getHue(), 'Editing one hue moved another.');
    }

    public function test_an_uploaded_cover_is_stored_with_its_derivatives(): void
    {
        $user = UserFactory::createOne();
        $goshuincho = GoshuinchoFactory::createOne(['owner' => $user, 'title' => 'With a cover']);
        $id = $goshuincho->getId();
        $this->client->loginUser($user);
        $this->client->request(Request::METHOD_GET, '/goshuincho/'.$id.'/edit');

        $this->client->submitForm('goshuincho_submit', [
            'goshuincho[title]' => 'With a cover',
            'goshuincho[coverFrontFile]' => $this->createImage(),
        ]);

        $this->assertResponseRedirects();
        $stored = $this->repository()->find($id);
        $this->assertNotNull($stored->getCoverFront(), 'The cover was not recorded on the goshuincho.');

        $root = $this->uploadsDir();
        $paths = [$stored->getCoverFront(), $stored->getCoverFrontMini(), $stored->getCoverFrontCard(), $stored->getCoverFrontFull()];

        foreach ($paths as $path) {
            $this->assertNotNull($path, 'A slot was left unrecorded on the row.');
            $this->assertFileExists($root.'/'.$path, 'A recorded path has no file behind it.');
        }

        $this->assertSame(96, getimagesize($root.'/'.$stored->getCoverFrontMini())[0], 'The mini column does not hold the mini derivative.');
        $this->assertSame(384, getimagesize($root.'/'.$stored->getCoverFrontCard())[0], 'The card column does not hold the card derivative.');

        $this->removeUploads(...$paths);
    }

    public function test_a_refused_upload_keeps_the_other_fields_and_stores_nothing(): void
    {
        $user = UserFactory::createOne();
        $goshuincho = GoshuinchoFactory::createOne(['owner' => $user, 'title' => 'Untouched']);
        $id = $goshuincho->getId();
        $this->client->loginUser($user);
        $this->client->request(Request::METHOD_GET, '/goshuincho/'.$id.'/edit');

        $crawler = $this->client->submitForm('goshuincho_submit', [
            'goshuincho[title]' => 'Renamed in the same submission',
            'goshuincho[coverFrontFile]' => $this->createTextFile(),
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY, 'A text file was accepted as a cover.');
        $this->assertStringContainsString('JPEG, PNG and WebP', $crawler->filter('main')->text(), 'The refusal did not name what is accepted.');
        $this->assertSame('Renamed in the same submission', $crawler->filter('#goshuincho_title')->attr('value'), 'The other fields were lost with the refusal.');

        $stored = $this->repository()->find($id);
        $this->assertNull($stored->getCoverFront(), 'A refused upload was recorded.');
        $this->assertSame('Untouched', $stored->getTitle(), 'A refused submission was persisted anyway.');
    }

    public function test_a_cover_can_be_removed_on_its_own(): void
    {
        $user = UserFactory::createOne();
        $goshuincho = GoshuinchoFactory::createOne([
            'owner' => $user,
            'title' => 'Two covers',
            'coverFront' => 'ab/cd/front.jpg',
            'coverFrontCard' => 'ab/cd/front-384.jpg',
            'coverBack' => 'ab/cd/back.jpg',
            'coverBackCard' => 'ab/cd/back-384.jpg',
        ]);
        $id = $goshuincho->getId();
        $this->client->loginUser($user);
        $this->client->request(Request::METHOD_GET, '/goshuincho/'.$id.'/edit');

        $this->client->submitForm('goshuincho_submit', [
            'goshuincho[title]' => 'Two covers',
            'goshuincho[removeCoverFront]' => true,
        ]);

        $this->assertResponseRedirects();
        $stored = $this->repository()->find($id);
        $this->assertNull($stored->getCoverFront(), 'The front cover was not removed.');
        $this->assertNull($stored->getCoverFrontCard(), 'The removed cover kept a derivative column.');
        $this->assertSame('ab/cd/back.jpg', $stored->getCoverBack(), 'Removing one cover took the other with it.');
        $this->assertSame('ab/cd/back-384.jpg', $stored->getCoverBackCard(), 'Removing one cover took the other derivative with it.');
    }

    public function test_a_cover_is_served_from_its_derivative(): void
    {
        $user = UserFactory::createOne();
        $goshuincho = GoshuinchoFactory::createOne(['owner' => $user, 'coverFront' => 'ab/cd/front.jpg', 'coverFrontFull' => 'ab/cd/front-1200.jpg']);
        $this->client->loginUser($user);

        $crawler = $this->client->request(Request::METHOD_GET, '/goshuincho/'.$goshuincho->getId());

        $this->assertStringContainsString('/uploads/ab/cd/front-1200.jpg', $crawler->filter('main figure img')->attr('src'), 'The cover is not served from its derivative.');
    }

    public function test_the_cities_and_prefectures_visited_are_counted_once_and_lead_to_their_pages(): void
    {
        $user = UserFactory::createOne();
        $goshuincho = GoshuinchoFactory::createOne(['owner' => $user]);
        $this->client->loginUser($user);

        $kanagawa = PrefectureFactory::createOne(['romanizedName' => 'Kanagawa']);
        $kamakura = CityFactory::createOne(['romanizedName' => 'Kamakura', 'prefecture' => $kanagawa]);
        $kyoto = PrefectureFactory::createOne(['romanizedName' => 'Kyōto']);
        $kyotoCity = CityFactory::createOne(['romanizedName' => 'Kyōto', 'prefecture' => $kyoto]);

        foreach ([1, 2] as $page) {
            GoshuinFactory::new()->in($goshuincho, $page)->on('2025-03-1'.$page)->create([
                'location' => LocationFactory::new(['romanizedName' => 'Hase-dera '.$page, 'city' => $kamakura, 'prefecture' => $kanagawa]),
            ]);
        }

        GoshuinFactory::new()->in($goshuincho, 3)->on('2025-04-02')->create([
            'location' => LocationFactory::new(['romanizedName' => 'Kiyomizu-dera', 'city' => $kyotoCity, 'prefecture' => $kyoto]),
        ]);

        $crawler = $this->client->request(Request::METHOD_GET, '/goshuincho/'.$goshuincho->getId());

        $this->assertCount(1, $crawler->filter('main a[href="/city/'.$kamakura->getId().'"]'), 'A city visited twice is named twice, or does not lead to its page.');
        $this->assertCount(1, $crawler->filter('main a[href="/city/'.$kyotoCity->getId().'"]'));
        $this->assertCount(1, $crawler->filter('main a[href="/prefecture/'.$kanagawa->getId().'"]'), 'A prefecture visited twice is named twice, or does not lead to its page.');

    }

    public function test_the_order_names_each_goshuin_by_its_place_and_its_day(): void
    {
        $user = UserFactory::createOne();
        $goshuincho = GoshuinchoFactory::createOne(['owner' => $user]);
        $this->client->loginUser($user);

        GoshuinFactory::new()->in($goshuincho, 1)->on('2025-03-14')
            ->create(['location' => LocationFactory::new(['romanizedName' => 'Kiyomizu-dera'])]);
        GoshuinFactory::new()->in($goshuincho, 2)->on('2025-04-02')
            ->create(['location' => LocationFactory::new(['romanizedName' => 'Kiyomizu-dera'])]);

        $rows = $this->client->request(Request::METHOD_GET, '/goshuincho/'.$goshuincho->getId().'/edit')
            ->filter('[data-order-target="row"]');

        $this->assertCount(2, $rows);
        $this->assertStringContainsString('March 14, 2025', $rows->eq(0)->text(), 'The order does not say which day a goshuin was received.');
        $this->assertStringContainsString('April 2, 2025', $rows->eq(1)->text(), 'Two visits to the same place cannot be told apart.');
    }

    public function test_a_goshuin_with_no_day_is_still_named_in_the_order(): void
    {
        $user = UserFactory::createOne();
        $goshuincho = GoshuinchoFactory::createOne(['owner' => $user]);
        $this->client->loginUser($user);

        GoshuinFactory::new()->in($goshuincho, 1)
            ->create(['receivedOn' => null, 'location' => LocationFactory::new(['romanizedName' => 'Undated'])]);
        GoshuinFactory::new()->in($goshuincho, 2)
            ->create(['location' => LocationFactory::new(['romanizedName' => 'Dated'])]);

        $rows = $this->client->request(Request::METHOD_GET, '/goshuincho/'.$goshuincho->getId().'/edit')
            ->filter('[data-order-target="row"]');

        $this->assertStringContainsString('Undated', $rows->eq(0)->text(), 'A goshuin with no day fell out of the order.');
    }

    public function test_the_form_puts_the_goshuin_back_in_the_order_it_submits(): void
    {
        $user = UserFactory::createOne();
        $goshuincho = GoshuinchoFactory::createOne(['owner' => $user, 'title' => 'Kansai']);
        $id = (string) $goshuincho->getId();
        $this->client->loginUser($user);

        $spot = 0;

        foreach (['Alpha', 'Beta', 'Gamma'] as $name) {
            GoshuinFactory::new()->in($goshuincho, ++$spot)
                ->create(['location' => LocationFactory::new(['romanizedName' => $name])]);
        }

        $crawler = $this->client->request(Request::METHOD_GET, '/goshuincho/'.$id.'/edit');
        $rows = $crawler->filter('[data-order-target="row"]');

        $this->assertCount(3, $rows, 'The form does not list the goshuin to order.');
        $this->assertSame(
            ['Alpha', 'Beta', 'Gamma'],
            $rows->each(static fn (Crawler $row): string => trim($row->filter('span.font-semibold')->text())),
            'The form does not list them in their current order.',
        );

        $ids = $crawler->filter('input[name="goshuin_order[]"]')->each(static fn (Crawler $field): string => (string) $field->attr('value'));
        $form = $crawler->selectButton('goshuincho_submit')->form();
        $sent = $form->getPhpValues();
        $sent['goshuin_order'] = [$ids[2], $ids[0], $ids[1]];

        $this->client->request(Request::METHOD_POST, $form->getUri(), $sent, $form->getPhpFiles());

        $this->assertResponseRedirects('/goshuincho/'.$id);
        $this->assertSame(
            ['Gamma', 'Alpha', 'Beta'],
            $this->client->followRedirect()->filter('main ol li img')->each(static fn (Crawler $image): string => (string) $image->attr('alt')),
            'The goshuincho page does not follow the order the form submitted.',
        );

        $goshuins = static::getContainer()->get(GoshuinRepository::class)->positions(
            $this->manager()->getRepository(Goshuincho::class)->find($id),
        );
        $this->assertSame([1, 2, 3], $goshuins, 'Reordering left the numbering broken.');
    }

    public function test_a_goshuincho_holding_one_goshuin_is_not_asked_to_order_it(): void
    {
        $user = UserFactory::createOne();
        $this->client->loginUser($user);
        $goshuincho = GoshuinchoFactory::createOne(['owner' => $user]);
        $id = (string) $goshuincho->getId();
        $place = LocationFactory::createOne();

        GoshuinFactory::new()->in($goshuincho)->create(['location' => $place]);

        $crawler = $this->client->request(Request::METHOD_GET, '/goshuincho/'.$id.'/edit');

        $this->assertCount(0, $crawler->filter('[data-order-target="row"]'), 'A goshuincho with one goshuin offered to reorder it.');
    }

    public function test_the_derived_attributes_are_read_back_from_the_goshuin(): void
    {
        $user = UserFactory::createOne();
        $goshuincho = GoshuinchoFactory::createOne(['owner' => $user, 'title' => 'Kansai']);
        $id = (string) $goshuincho->getId();
        $this->client->loginUser($user);

        $spot = 0;

        foreach ([
            ['Fushimi Inari-taisha', '2025-03-14', 500, 34.9671, 135.7727],
            ['Kiyomizu-dera', '2025-03-14', 300, 34.9949, 135.7850],
            ['Tōdai-ji', '2025-03-21', 500, 34.6889, 135.8398],
        ] as [$name, $day, $price, $latitude, $longitude]) {
            GoshuinFactory::new()->in($goshuincho, ++$spot)->create([
                'location' => LocationFactory::new([
                    'romanizedName' => $name,
                    'latitude' => $latitude,
                    'longitude' => $longitude,
                ]),
                'receivedOn' => new \DateTimeImmutable($day),
                'price' => $price,
            ]);
        }

        $main = $this->client->request(Request::METHOD_GET, '/goshuincho/'.$id)->filter('main');
        $text = $main->text();

        $this->assertStringContainsString('3', $text, 'The goshuin are not counted.');
        $this->assertStringContainsString('8 days', $text, 'The eight days between the first and the last were not counted.');
        $groups = $main->filter('ol > li > ol');
        $this->assertCount(2, $groups, 'The trip did not group the goshuin under one separator per day.');
        $this->assertCount(2, $groups->eq(0)->filter('li'), 'Two goshuin received the same day were not grouped together.');
        $this->assertStringContainsString('7 days later', $text, 'The interval between two goshuin is not named.');
        $this->assertStringContainsString('3 places', $text, 'The map does not say how many places it carries.');

        $markers = json_decode((string) $main->filter('[data-controller="map"]')->attr('data-map-markers-value'), true);
        $this->assertCount(3, $markers, 'The map does not carry one marker per goshuin with coordinates.');
        $this->assertSame([1, 2, 3], array_column($markers, 'number'), 'The pins are not numbered in position order.');
        $this->assertSame('numbered', $main->filter('[data-controller="map"]')->attr('data-map-mode-value'));
        $this->assertCount(3, $main->filter('[data-controller="map"] ul.sr li'), 'The marker set has no readable list.');

        $this->assertSame(
            ['1', '2', '3'],
            array_slice($main->filter('[data-index]')->each(static fn (Crawler $node): string => (string) $node->attr('data-index')), 0, 3),
            'The trip rows and the cards do not share the index the highlight is driven by.',
        );
    }

    public function test_the_map_pins_take_the_colour_the_goshuincho_was_given(): void
    {
        $user = UserFactory::createOne();
        $goshuincho = GoshuinchoFactory::createOne(['owner' => $user, 'hue' => 210]);
        $this->client->loginUser($user);

        GoshuinFactory::new()->in($goshuincho)->create([
            'location' => LocationFactory::new([
                'romanizedName' => 'Kiyomizu-dera',
                'latitude' => 34.9949,
                'longitude' => 135.7850,
            ]),
        ]);

        $map = $this->client->request(Request::METHOD_GET, '/goshuincho/'.$goshuincho->getId())->filter('main [data-controller="map"]');
        $markers = json_decode((string) $map->attr('data-map-markers-value'), true);

        $this->assertSame(210, $markers[0]['hue'], 'The pin does not carry the colour chosen for the goshuincho.');
    }

    public function test_the_index_lists_the_goshuincho_held_and_opens_each_one(): void
    {
        $user = UserFactory::createOne();
        $this->client->loginUser($user);
        GoshuinchoFactory::createOne(['owner' => $user, 'title' => 'Kantō']);
        $kansai = GoshuinchoFactory::createOne(['owner' => $user, 'title' => 'Kansai']);

        $crawler = $this->client->request(Request::METHOD_GET, '/goshuincho');

        $this->assertResponseIsSuccessful();
        $cards = $crawler->filter('main ul li a');
        $this->assertCount(2, $cards, 'The index does not list every goshuincho.');
        $this->assertSame('/goshuincho/'.$kansai->getId(), $cards->first()->attr('href'), 'A goshuincho does not open its own page.');
    }

    public function test_the_index_holds_no_other_collectors_goshuincho(): void
    {
        $owner = UserFactory::createOne();
        GoshuinchoFactory::createOne(['owner' => $owner, 'title' => 'Not yours']);
        $this->client->loginUser(UserFactory::createOne());

        $crawler = $this->client->request(Request::METHOD_GET, '/goshuincho');

        $this->assertStringNotContainsString('Not yours', $crawler->filter('main')->text(), 'A foreign goshuincho reached the index.');
    }

    public function test_the_index_narrows_to_the_searched_title(): void
    {
        $user = UserFactory::createOne();
        $this->client->loginUser($user);
        GoshuinchoFactory::createOne(['owner' => $user, 'title' => 'Kantō']);
        GoshuinchoFactory::createOne(['owner' => $user, 'title' => 'Kansai']);

        $crawler = $this->client->request(Request::METHOD_GET, '/goshuincho?q=kans');

        $this->assertCount(1, $crawler->filter('main ul li a'), 'The search does not narrow the index.');
        $this->assertStringContainsString('Kansai', $crawler->filter('main ul li a')->text());
    }

    public function test_photographs_added_on_creation_are_shown_in_the_order_added(): void
    {
        $user = UserFactory::createOne();
        $userId = $user->getId();
        $this->client->loginUser($user);

        $this->send('/goshuincho/add', ['title' => 'Photographed'], [
            'photo_add' => ['goshuincho' => [$this->createImage(), $this->createImage()]],
            'photo_add_label' => ['goshuincho' => ['The first page', 'The spine']],
        ]);

        $stored = $this->repository()->findOneBy(['title' => 'Photographed']);
        $photos = $stored->getPhotos();

        $this->assertSame([1, 2], $photos->map(static fn (GoshuinchoPhoto $photo): ?int => $photo->getPosition())->toArray(), 'The photographs are not numbered from one.');
        $this->assertSame([$userId, $userId], $photos->map(static fn (GoshuinchoPhoto $photo): ?string => $photo->getOwner()?->getId())->toArray(), 'A photograph does not belong to the collector.');

        $page = $this->client->request(Request::METHOD_GET, '/goshuincho/'.$stored->getId());
        $this->assertSame(
            ['The first page', 'The spine'],
            $page->filter('main .gallery-image')->each(static fn (Crawler $image): string => (string) $image->attr('alt')),
            'The page does not show the photographs in the order added.',
        );

        $this->discard($stored->getId());
    }

    public function test_the_photographs_are_labelled_reordered_and_removed_without_a_gap(): void
    {
        $user = UserFactory::createOne();
        $id = GoshuinchoFactory::createOne(['owner' => $user, 'title' => 'Reworked'])->getId();
        $this->client->loginUser($user);

        $this->send('/goshuincho/'.$id.'/edit', [], [
            'photo_add' => ['goshuincho' => [$this->createImage(), $this->createImage(), $this->createImage()]],
            'photo_add_label' => ['goshuincho' => ['First', 'Second', 'Third']],
        ]);

        [$first, $second, $third] = $this->repository()->find($id)->getPhotos()
            ->map(static fn (GoshuinchoPhoto $photo): string => $photo->getId())->toArray();

        $this->send('/goshuincho/'.$id.'/edit', [], [
            'photo_order' => ['goshuincho' => [$third, $second, $first]],
            'photo_label' => ['goshuincho' => [$first => '  ', $third => 'Now first']],
            'photo_remove' => ['goshuincho' => [$second]],
        ]);

        $photos = $this->repository()->find($id)->getPhotos();

        $this->assertSame([$third, $first], $photos->map(static fn (GoshuinchoPhoto $photo): string => $photo->getId())->toArray(), 'The submitted order was not kept, or the removed photograph survived.');
        $this->assertSame([1, 2], $photos->map(static fn (GoshuinchoPhoto $photo): ?int => $photo->getPosition())->toArray(), 'Removing a photograph left a gap in the numbering.');
        $this->assertSame(['Now first', null], $photos->map(static fn (GoshuinchoPhoto $photo): ?string => $photo->getLabel())->toArray(), 'A blank label was stored as a string.');

        $this->discard($id);
    }

    public function test_a_photograph_that_is_not_an_image_is_refused_without_taking_the_others_down(): void
    {
        $user = UserFactory::createOne();
        $id = GoshuinchoFactory::createOne(['owner' => $user, 'title' => 'Half refused'])->getId();
        $this->client->loginUser($user);

        $this->send('/goshuincho/'.$id.'/edit', [], [
            'photo_add' => ['goshuincho' => [$this->createTextFile(), $this->createImage()]],
        ]);

        $photos = $this->repository()->find($id)->getPhotos();
        $this->assertCount(1, $photos, 'The refused file was stored, or it took the valid one down with it.');
        $this->assertFileExists($this->uploadsDir().'/'.$photos->first()->getImage(), 'The accepted image has no file behind it.');

        $this->discard($id);
    }

    public function test_the_photographs_close_the_left_column_and_carry_no_control(): void
    {
        $user = UserFactory::createOne();
        $id = GoshuinchoFactory::createOne(['owner' => $user, 'title' => 'Shown'])->getId();
        $this->client->loginUser($user);

        $this->send('/goshuincho/'.$id.'/edit', [], [
            'photo_add' => ['goshuincho' => [$this->createImage(), $this->createImage()]],
        ]);

        $page = $this->client->request(Request::METHOD_GET, '/goshuincho/'.$id);

        $this->assertCount(2, $page->filter('main > .stack')->first()->children()->last()->filter('.gallery-image'), 'The photographs do not close the left column.');
        $this->assertCount(0, $page->filter('main form, main input, main select, main textarea'), 'The goshuincho page carries a control.');
        $this->assertCount(1, $page->filter('main button'), 'The goshuincho page carries a button other than the lightbox one.');
        $this->assertCount(1, $page->filter('main dialog.lightbox button'), 'The lone button is not the lightbox one.');
        $this->assertCount(2, $page->filter('main .gallery a[data-action="lightbox#open"]'), 'The photographs do not open in the lightbox.');

        $this->discard($id);
    }

    public function test_a_goshuincho_without_photographs_shows_no_gallery(): void
    {
        $user = UserFactory::createOne();
        $goshuincho = GoshuinchoFactory::createOne(['owner' => $user]);
        $this->client->loginUser($user);

        $page = $this->client->request(Request::METHOD_GET, '/goshuincho/'.$goshuincho->getId());

        $this->assertResponseIsSuccessful();
        $this->assertCount(0, $page->filter('main .gallery-image'));
        $this->assertCount(0, $page->filter('main dialog.lightbox'), 'A lightbox was mounted with nothing to show.');
        $this->assertCount(0, $page->filter('main .gallery a[data-action="lightbox#open"]'), 'An empty gallery section was shown.');
    }

    public function test_both_forms_offer_the_gallery_and_the_edit_form_carries_the_photographs_already_there(): void
    {
        $user = UserFactory::createOne();
        $id = GoshuinchoFactory::createOne(['owner' => $user, 'title' => 'Offered'])->getId();
        $this->client->loginUser($user);

        $creation = $this->client->request(Request::METHOD_GET, '/goshuincho/add');
        $this->assertCount(1, $creation->filter('form input[type="file"][name="photo_add[goshuincho][]"]'), 'The creation form offers no gallery.');

        $this->send('/goshuincho/'.$id.'/edit', [], [
            'photo_add' => ['goshuincho' => [$this->createImage()]],
        ]);

        $photo = $this->repository()->find($id)->getPhotos()->first()->getId();
        $edition = $this->client->request(Request::METHOD_GET, '/goshuincho/'.$id.'/edit');

        $this->assertCount(1, $edition->filter('form input[type="file"][name="photo_add[goshuincho][]"]'), 'The edit form offers no gallery.');
        $this->assertCount(1, $edition->filter('form input[name="photo_order[goshuincho][]"][value="'.$photo.'"]'), 'The edit form does not carry the photograph already there.');
        $this->assertCount(1, $edition->filter('form input[name="photo_label[goshuincho]['.$photo.']"]'), 'The edit form offers no label for the photograph already there.');
        $this->assertCount(1, $edition->filter('form input[name="photo_remove[goshuincho][]"][value="'.$photo.'"]'), 'The edit form offers no way to remove the photograph already there.');

        $this->discard($id);
    }

    public function test_deleting_a_goshuincho_removes_its_photographs_and_their_files(): void
    {
        $user = UserFactory::createOne();
        $id = GoshuinchoFactory::createOne(['owner' => $user, 'title' => 'Thrown away'])->getId();
        $this->client->loginUser($user);

        $this->send('/goshuincho/'.$id.'/edit', [], [
            'photo_add' => ['goshuincho' => [$this->createImage(), $this->createImage()]],
        ]);

        $paths = [];

        foreach ($this->repository()->find($id)->getPhotos() as $photo) {
            array_push($paths, $photo->getImage(), $photo->getImageMini(), $photo->getImageCard(), $photo->getImageFull());
        }

        $paths = array_values(array_filter($paths));
        $this->assertNotEmpty($paths);

        $this->client->request(Request::METHOD_GET, '/goshuincho/'.$id.'/delete');
        $this->client->submitForm('delete_submit');
        $this->assertResponseRedirects();

        $this->assertCount(0, $this->unfiltered()->getRepository(GoshuinchoPhoto::class)->findAll(), 'A photograph outlived its goshuincho.');

        foreach ($paths as $path) {
            $this->assertFileDoesNotExist($this->uploadsDir().'/'.$path, 'A file outlived its photograph.');
        }
    }

    /**
     * @param array<string, string> $fields
     * @param array<string, mixed>  $photographs
     */
    private function send(string $url, array $fields, array $photographs): void
    {
        $form = $this->client->request(Request::METHOD_GET, $url)->selectButton('goshuincho_submit')->form();

        $added = $photographs['photo_add'] ?? [];
        unset($photographs['photo_add']);

        $values = $form->getPhpValues();
        $values['goshuincho'] = [...$values['goshuincho'], ...$fields];

        $this->client->request(
            Request::METHOD_POST,
            $form->getUri(),
            [...$values, ...$photographs],
            [...$form->getPhpFiles(), ...($added === [] ? [] : ['photo_add' => $added])],
        );

        $this->assertResponseRedirects();
    }

    private function discard(string $id): void
    {
        foreach ($this->repository()->find($id)->getPhotos() as $photo) {
            $this->removeUploads($photo->getImage(), $photo->getImageMini(), $photo->getImageCard(), $photo->getImageFull());
        }
    }

    private function repository(): GoshuinchoRepository
    {
        $this->manager();

        return static::getContainer()->get(GoshuinchoRepository::class);
    }

    /**
     * @return list<Goshuincho>
     */
    private function ignoringOwnership(): array
    {
        return $this->unfiltered()->getRepository(Goshuincho::class)->findBy([], ['createdAt' => 'ASC']);
    }
}
