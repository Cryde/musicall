<?php

declare(strict_types=1);

namespace App\Tests\Api\User\Profile;

use App\Entity\Musician\MusicianAnnounce;
use App\Entity\Service\ServiceAvailability;
use App\Entity\Service\ServiceOffer;
use App\Enum\Musician\AvailabilityStatus;
use App\Enum\Musician\MediaPlatform;
use App\Enum\Musician\SkillLevel;
use App\Enum\Service\OfferUnit;
use App\Enum\SocialPlatform;
use App\Enum\Teacher\DayOfWeek;
use App\Enum\Teacher\SessionDuration;
use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Factory\Attribute\InstrumentFactory;
use App\Tests\Factory\Attribute\StyleFactory;
use App\Tests\Factory\Musician\MusicianProfileFactory;
use App\Tests\Factory\Musician\MusicianProfileInstrumentFactory;
use App\Tests\Factory\Musician\MusicianProfileMediaFactory;
use App\Tests\Factory\Profile\ProfilePostFactory;
use App\Tests\Factory\Service\ServiceFactory;
use App\Tests\Factory\Service\ServiceInstrumentFactory;
use App\Tests\Factory\Service\ServiceMediaFactory;
use App\Tests\Factory\User\MusicianAnnounceFactory;
use App\Tests\Factory\User\UserFactory;
use App\Tests\Factory\User\UserSocialLinkFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Attribute\ResetDatabase;


#[ResetDatabase]
class PublicProfileTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;

    public function test_get_public_profile_success(): void
    {
        $user = UserFactory::new()->asBaseUser()->create([
            'username' => 'publicuser',
            'email' => 'publicuser@test.com',
        ]);
        $profile = $user->profile;
        $profile->bio = 'Test bio content';
        $profile->location = 'Paris, France';
        $profile->isPublic = true;
        \Zenstruck\Foundry\Persistence\save($user);

        $this->client->request('GET', '/api/user/profile/publicuser');
        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/PublicProfile',
            '@id' => '/api/user/profile/publicuser',
            '@type' => 'PublicProfile',
            'username' => 'publicuser',
            'user_id' => $user->id,
            'bio' => 'Test bio content',
            'location' => 'Paris, France',
            'member_since' => '1990-01-02T02:03:04+00:00',
            'is_public' => true,
            'social_links' => [],
            'musician_announces' => [],
            'has_musician_profile' => false,
            'has_teacher_profile' => false,
            'services' => [],
        ]);
    }

    public function test_get_public_profile_with_social_links(): void
    {
        $user = UserFactory::new()->asBaseUser()->create([
            'username' => 'socialuser',
            'email' => 'socialuser@test.com',
        ]);
        $profile = $user->profile;
        $profile->bio = 'Musician bio';
        $profile->isPublic = true;
        \Zenstruck\Foundry\Persistence\save($user);

        UserSocialLinkFactory::new()->create([
            'profile' => $profile,
            'platform' => SocialPlatform::YOUTUBE,
            'url' => 'https://www.youtube.com/@socialuser',
        ]);

        $this->client->request('GET', '/api/user/profile/socialuser');
        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/PublicProfile',
            '@id' => '/api/user/profile/socialuser',
            '@type' => 'PublicProfile',
            'username' => 'socialuser',
            'user_id' => $user->id,
            'bio' => 'Musician bio',
            'member_since' => '1990-01-02T02:03:04+00:00',
            'is_public' => true,
            'social_links' => [
                [
                    '@type' => 'PublicProfileSocialLink',
                    'platform' => 'youtube',
                    'platform_label' => 'YouTube',
                    'url' => 'https://www.youtube.com/@socialuser',
                ],
            ],
            'musician_announces' => [],
            'has_musician_profile' => false,
            'has_teacher_profile' => false,
            'services' => [],
        ]);
    }

    public function test_get_public_profile_with_musician_announces(): void
    {
        $user = UserFactory::new()->asBaseUser()->create([
            'username' => 'musician',
            'email' => 'musician@test.com',
        ]);
        $profile = $user->profile;
        $profile->isPublic = true;
        \Zenstruck\Foundry\Persistence\save($user);

        $instrument = InstrumentFactory::new()->asGuitar()->create();
        $style = StyleFactory::new()->create(['name' => 'Rock']);

        $announce = MusicianAnnounceFactory::new()->create([
            'author' => $user,
            'instrument' => $instrument,
            'type' => MusicianAnnounce::TYPE_MUSICIAN,
            'locationName' => 'Paris',
            'styles' => [$style],
            'creationDatetime' => \DateTimeImmutable::createFromFormat(\DateTimeInterface::ATOM, '2024-01-15T10:30:00+00:00'),
        ]);

        $this->client->request('GET', '/api/user/profile/musician');
        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/PublicProfile',
            '@id' => '/api/user/profile/musician',
            '@type' => 'PublicProfile',
            'username' => 'musician',
            'user_id' => $user->id,
            'member_since' => '1990-01-02T02:03:04+00:00',
            'is_public' => true,
            'social_links' => [],
            'musician_announces' => [
                [
                    '@type' => 'PublicProfileAnnounce',
                    'id' => $announce->id,
                    'creation_datetime' => '2024-01-15T10:30:00+00:00',
                    'type' => MusicianAnnounce::TYPE_MUSICIAN,
                    'instrument_name' => 'Guitariste',
                    'location_name' => 'Paris',
                    'styles' => ['Rock'],
                ],
            ],
            'has_musician_profile' => false,
            'has_teacher_profile' => false,
            'services' => [],
        ]);
    }

    /** The left column says what the member does (#1317), from the profile alone: no musician or teacher page view. */
    public function test_get_public_profile_says_what_the_member_does(): void
    {
        $user = UserFactory::new()->asBaseUser()->create(['username' => 'julien', 'email' => 'julien@test.com']);
        $guitar = InstrumentFactory::new()->asGuitar()->create();
        $drum = InstrumentFactory::new()->asDrum()->create();
        $rock = StyleFactory::new()->asRock()->create();

        $musicianProfile = MusicianProfileFactory::new()->create([
            'user' => $user,
            'availabilityStatus' => AvailabilityStatus::OPEN_TO_COLLABORATIONS,
            'styles' => [$rock],
            'bands' => [
                ['name' => 'Les Anciens', 'style_id' => null, 'role' => null, 'current' => false, 'url' => null],
                ['name' => 'Ardent', 'style_id' => $rock->id, 'role' => 'Guitare', 'current' => true, 'url' => 'https://ardent.bandcamp.com'],
            ],
        ]);
        // Added weakest first: the profile reads them strongest first.
        MusicianProfileInstrumentFactory::new()->create(['musicianProfile' => $musicianProfile, 'instrument' => $drum, 'skillLevel' => SkillLevel::BEGINNER]);
        MusicianProfileInstrumentFactory::new()->create(['musicianProfile' => $musicianProfile, 'instrument' => $guitar, 'skillLevel' => SkillLevel::PROFESSIONAL]);

        // Added second but placed first: « Écouter » plays them in the order the member set.
        $demo = MusicianProfileMediaFactory::new()->asSoundCloud()->create(['musicianProfile' => $musicianProfile, 'title' => 'Les heures creuses', 'position' => 1]);
        $live = MusicianProfileMediaFactory::new()->asYouTube()->create(['musicianProfile' => $musicianProfile, 'title' => 'Live au Botanique', 'position' => 0]);

        $teacherProfile = ServiceFactory::new()->teaching()->create(['user' => $user, 'offersTrial' => true, 'trialPrice' => 0]);
        $lesson = ServiceMediaFactory::new()->create([
            'service' => $teacherProfile,
            'platform' => MediaPlatform::SPOTIFY,
            'url' => 'https://open.spotify.com/track/4uLU6hMCjMI75M1A2tKUQC',
            'embedId' => 'track/4uLU6hMCjMI75M1A2tKUQC',
            'title' => 'Les arpèges',
        ]);
        ServiceInstrumentFactory::new()->create(['service' => $teacherProfile, 'instrument' => $guitar]);
        // Added longest first: the page reads them shortest first.
        foreach ([[SessionDuration::ONE_HOUR, 4500], [SessionDuration::THIRTY_MINUTES, 2500]] as [$duration, $price]) {
            $pricing = new ServiceOffer();
            $pricing->unit = OfferUnit::Lesson;
            $pricing->quantity = $duration->getMinutes();
            $pricing->price = $price;
            $teacherProfile->addOffer($pricing);
        }
        $slot = new ServiceAvailability();
        $slot->dayOfWeek = DayOfWeek::WEDNESDAY;
        $slot->startTime = new \DateTimeImmutable('14:00');
        $slot->endTime = new \DateTimeImmutable('18:00');
        $teacherProfile->addAvailability($slot);
        \Zenstruck\Foundry\Persistence\save($teacherProfile);
        $user->musicianProfile = $musicianProfile;
        \Zenstruck\Foundry\Persistence\save($user);
        self::getContainer()->get(EntityManagerInterface::class)->clear();

        $this->client->request('GET', '/api/user/profile/julien');

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/PublicProfile',
            '@id' => '/api/user/profile/julien',
            '@type' => 'PublicProfile',
            'username' => 'julien',
            'user_id' => $user->id,
            'member_since' => '1990-01-02T02:03:04+00:00',
            'is_public' => true,
            'social_links' => [],
            'musician_announces' => [],
            'has_musician_profile' => true,
            'has_teacher_profile' => true,
            'musician' => [
                '@type' => 'PublicProfileMusician',
                'availability_status' => 'open_to_collaborations',
                'availability_status_label' => 'Ouvert aux collaborations',
                'instruments' => [
                    [
                        '@type' => 'PublicMusicianProfileInstrument',
                        'instrument_id' => $guitar->id,
                        'instrument_name' => 'Guitariste',
                        'skill_level' => 'professional',
                        'skill_level_label' => 'Professionnel',
                    ],
                    [
                        '@type' => 'PublicMusicianProfileInstrument',
                        'instrument_id' => $drum->id,
                        'instrument_name' => 'Batteur',
                        'skill_level' => 'beginner',
                        'skill_level_label' => 'Débutant',
                    ],
                ],
                'styles' => [
                    ['@type' => 'PublicMusicianProfileStyle', 'id' => $rock->id, 'name' => 'Rock'],
                ],
                'media' => [
                    [
                        '@type' => 'ProfileWallMedia',
                        'id' => $live->id,
                        'profile' => 'musician',
                        'platform' => 'youtube',
                        'platform_label' => 'YouTube',
                        'url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
                        'embed_id' => 'dQw4w9WgXcQ',
                        'title' => 'Live au Botanique',
                    ],
                    [
                        '@type' => 'ProfileWallMedia',
                        'id' => $demo->id,
                        'profile' => 'musician',
                        'platform' => 'soundcloud',
                        'platform_label' => 'SoundCloud',
                        'url' => 'https://soundcloud.com/artist/track',
                        'embed_id' => 'artist/track',
                        'title' => 'Les heures creuses',
                    ],
                ],
                // As the member saved them; the page puts the current ones first.
                'bands' => [
                    ['@type' => 'MusicianProfileBand', 'name' => 'Les Anciens', 'current' => false],
                    [
                        '@type' => 'MusicianProfileBand',
                        'name' => 'Ardent',
                        'style_id' => $rock->id,
                        'style_name' => 'Rock',
                        'role' => 'Guitare',
                        'current' => true,
                        'url' => 'https://ardent.bandcamp.com',
                    ],
                ],
            ],
            'teacher' => [
                '@type' => 'PublicProfileTeacher',
                'instruments' => [
                    ['@type' => 'TeacherProfileInstrument', 'instrument_id' => $guitar->id, 'instrument_name' => 'Guitare'],
                ],
                'offers_trial' => true,
                'trial_price' => 0,
                'pricing' => [
                    ['@type' => 'TeacherProfilePricing', 'duration' => '30min', 'price' => 2500],
                    ['@type' => 'TeacherProfilePricing', 'duration' => '1h', 'price' => 4500],
                ],
                'media' => [
                    [
                        '@type' => 'ProfileWallMedia',
                        'id' => $lesson->id,
                        'profile' => 'teacher',
                        'platform' => 'spotify',
                        'platform_label' => 'Spotify',
                        'url' => 'https://open.spotify.com/track/4uLU6hMCjMI75M1A2tKUQC',
                        'embed_id' => 'track/4uLU6hMCjMI75M1A2tKUQC',
                        'title' => 'Les arpèges',
                    ],
                ],
                'availability' => [
                    ['@type' => 'TeacherProfileAvailability', 'day_of_week' => 'wednesday', 'day_of_week_order' => 3, 'start_time' => '14:00', 'end_time' => '18:00'],
                ],
            ],
            // The same teaching, as one of their services (#1415): its shortest lesson is its cheapest.
            'services' => [
                [
                    '@type' => 'PublicProfileService',
                    'id' => $teacherProfile->id,
                    'kind' => 'teaching',
                    'status' => 'published',
                    'url' => 'http://localhost/u/julien/teacher',
                    'price' => 2500,
                    'price_unit' => 'lesson',
                    'price_quantity' => 30,
                ],
            ],
        ]);
    }

    public function test_get_public_profile_not_found(): void
    {
        $this->client->request('GET', '/api/user/profile/nonexistentuser');
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/404',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'status' => 404,
            'type' => '/errors/404',
            'detail' => 'Profil non trouvé',
            'description' => 'Profil non trouvé',
        ]);
    }

    public function test_get_public_profile_private_returns_not_found(): void
    {
        $user = UserFactory::new()->asBaseUser()->create([
            'username' => 'privateuser',
            'email' => 'privateuser@test.com',
        ]);
        $profile = $user->profile;
        $profile->isPublic = false;
        \Zenstruck\Foundry\Persistence\save($user);

        $this->client->request('GET', '/api/user/profile/privateuser');
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/404',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'status' => 404,
            'type' => '/errors/profile-private',
            'detail' => 'Ce profil est privé',
            'description' => 'Ce profil est privé',
        ]);
    }

    public function test_get_public_profile_private_is_not_found_for_another_member(): void
    {
        $user = UserFactory::new()->asBaseUser()->create(['username' => 'privateuser', 'email' => 'privateuser@test.com']);
        $user->profile->isPublic = false;
        \Zenstruck\Foundry\Persistence\save($user);
        $viewer = UserFactory::new()->asBaseUser()->create(['username' => 'viewer', 'email' => 'viewer@test.com']);

        $this->client->loginUser($viewer);
        $this->client->request('GET', '/api/user/profile/privateuser');
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/404',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'status' => 404,
            'type' => '/errors/profile-private',
            'detail' => 'Ce profil est privé',
            'description' => 'Ce profil est privé',
        ]);
    }

    /** Its owner still sees a private profile, to edit it in place (#1317); visitors get the 404 above. */
    public function test_get_public_profile_private_is_shown_to_its_owner(): void
    {
        $user = UserFactory::new()->asBaseUser()->create([
            'username' => 'privateowner',
            'email' => 'privateowner@test.com',
        ]);
        $user->profile->isPublic = false;
        \Zenstruck\Foundry\Persistence\save($user);

        $this->client->loginUser($user);
        $this->client->request('GET', '/api/user/profile/privateowner');
        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/PublicProfile',
            '@id' => '/api/user/profile/privateowner',
            '@type' => 'PublicProfile',
            'username' => 'privateowner',
            'user_id' => $user->id,
            'member_since' => '1990-01-02T02:03:04+00:00',
            'is_public' => false,
            'has_posts' => false,
            'social_links' => [],
            'musician_announces' => [],
            'has_musician_profile' => false,
            'has_teacher_profile' => false,
            'services' => [],
        ]);
    }

    /** For the owner's checklist (#1317): « Ton premier post ». Visitors are not told (the bodies above). */
    public function test_get_public_profile_tells_its_owner_whether_they_have_posted(): void
    {
        $user = UserFactory::new()->asBaseUser()->create(['username' => 'poster', 'email' => 'poster@test.com']);
        ProfilePostFactory::new()->create(['author' => $user]);

        $this->client->loginUser($user);
        $this->client->request('GET', '/api/user/profile/poster');
        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/PublicProfile',
            '@id' => '/api/user/profile/poster',
            '@type' => 'PublicProfile',
            'username' => 'poster',
            'user_id' => $user->id,
            'member_since' => '1990-01-02T02:03:04+00:00',
            'is_public' => true,
            'has_posts' => true,
            'social_links' => [],
            'musician_announces' => [],
            'has_musician_profile' => false,
            'has_teacher_profile' => false,
            'services' => [],
        ]);
    }

    public function test_get_public_profile_with_empty_bio_and_location(): void
    {
        $user = UserFactory::new()->asBaseUser()->create([
            'username' => 'emptyprofile',
            'email' => 'emptyprofile@test.com',
        ]);
        $profile = $user->profile;
        $profile->bio = null;
        $profile->location = null;
        $profile->isPublic = true;
        \Zenstruck\Foundry\Persistence\save($user);

        $this->client->request('GET', '/api/user/profile/emptyprofile');
        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/PublicProfile',
            '@id' => '/api/user/profile/emptyprofile',
            '@type' => 'PublicProfile',
            'username' => 'emptyprofile',
            'user_id' => $user->id,
            'member_since' => '1990-01-02T02:03:04+00:00',
            'is_public' => true,
            'social_links' => [],
            'musician_announces' => [],
            'has_musician_profile' => false,
            'has_teacher_profile' => false,
            'services' => [],
        ]);
    }
}
