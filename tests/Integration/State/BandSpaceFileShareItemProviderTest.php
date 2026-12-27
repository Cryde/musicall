<?php

declare(strict_types=1);

namespace App\Tests\Integration\State;

use ApiPlatform\Metadata\Delete;
use App\State\Provider\BandSpace\File\BandSpaceFileShareItemProvider;
use App\Tests\Factory\BandSpace\BandSpaceFactory;
use App\Tests\Factory\BandSpace\BandSpaceMembershipFactory;
use App\Tests\Factory\BandSpace\File\BandSpaceFileFactory;
use App\Tests\Factory\BandSpace\File\BandSpaceFileShareFactory;
use App\Tests\Factory\User\UserFactory;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Zenstruck\Foundry\Attribute\ResetDatabase;

/** Driven at the provider: the only operation that uses it is the DELETE, which answers without a body. */
#[ResetDatabase]
class BandSpaceFileShareItemProviderTest extends KernelTestCase
{
    use ClockSensitiveTrait;

    #[TestWith(['2026-06-15 09:59:59', false], 'expired a second ago')]
    #[TestWith(['2026-06-15 10:00:00', false], 'expires now')]
    #[TestWith(['2026-06-15 10:00:01', true], 'expires in a second')]
    public function test_a_share_is_active_until_the_second_it_expires(string $expiry, bool $isActive): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $container = self::getContainer();
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();
        $share = BandSpaceFileShareFactory::new([
            'bandSpaceFile' => BandSpaceFileFactory::new(['bandSpace' => $bandSpace, 'createdBy' => $user]),
            'createdBy' => $user,
            'expiryDatetime' => new \DateTimeImmutable($expiry),
        ])->create();
        $container->get('security.token_storage')->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));

        $resource = $container->get(BandSpaceFileShareItemProvider::class)->provide(new Delete(), ['bandSpaceId' => $bandSpace->id, 'id' => $share->id]);

        $this->assertSame((string) $share->id, $resource?->id);
        $this->assertSame($isActive, $resource->isActive);
    }
}
