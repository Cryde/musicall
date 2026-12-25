<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service\File;

use App\Entity\Image\UserProfilePicture;
use App\Entity\User;
use App\Service\File\StoredFileReplacer;
use App\Tests\Double\RecordedLogs;
use App\Tests\Double\UnreliableStorageAdapter;
use App\Tests\Factory\User\UserFactory;
use App\Tests\Factory\User\UserProfilePictureFactory;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use League\Flysystem\UnableToDeleteFile;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Zenstruck\Foundry\Attribute\ResetDatabase;

/** The new file is stored, then saved, and only then does the old one go (#1576). */
#[ResetDatabase]
class StoredFileReplacerTest extends KernelTestCase
{
    private const string FOLDER = 'images/user/profile';
    private const string PICTURE_FIXTURE = __DIR__ . '/../../../Api/User/fixtures/image-ok.jpeg';

    private UnreliableStorageAdapter $storage;

    protected function setUp(): void
    {
        self::bootKernel();
        parent::setUp();
        $this->storage = UnreliableStorageAdapter::installIn(self::getContainer());
    }

    public function test_the_old_file_goes_once_the_new_one_is_stored_and_saved(): void
    {
        $user = $this->memberWithPicture();
        $newPicture = $this->upload($user);
        $filesWhileSaving = [];

        $this->replacer()->replace(['user' => $user], $user->profilePicture, $newPicture, 'imageFile', function (?UserProfilePicture $picture) use ($user, &$filesWhileSaving): void {
            $user->profilePicture = $picture;
            $filesWhileSaving[] = $this->storedNames();
        });

        // Read twice: as the old row goes, then as the new one takes its place.
        $this->assertSame([[$newPicture->imageName, 'old.jpg'], [$newPicture->imageName, 'old.jpg']], $filesWhileSaving);
        $this->assertSame([$newPicture->imageName], $this->storedNames());
        $this->assertSame([$newPicture->imageName], $this->savedNames($user));
    }

    public function test_a_row_that_cannot_be_saved_takes_its_file_back_and_the_old_one_stays(): void
    {
        $user = $this->memberWithPicture();

        try {
            $this->replacer()->replace(['user' => $user], $user->profilePicture, $this->upload($user), 'imageFile', static function (?UserProfilePicture $picture) use ($user): void {
                $user->profilePicture = $picture;
                if ($picture instanceof UserProfilePicture) {
                    throw new \RuntimeException('the new row cannot be saved');
                }
            });
            $this->fail('The replacement was expected to fail');
        } catch (\RuntimeException $exception) {
            $this->assertSame('the new row cannot be saved', $exception->getMessage());
        }

        $this->assertSame(['old.jpg'], $this->storedNames());
        $this->assertSame(['old.jpg'], $this->savedNames($user));
    }

    public function test_an_old_file_the_storage_refuses_to_delete_is_logged_and_the_replacement_stands(): void
    {
        $records = RecordedLogs::installIn(self::getContainer());
        $user = $this->memberWithPicture();
        $newPicture = $this->upload($user);
        $this->storage->refusesDeletions = true;

        $this->replacer()->replace(['user' => $user], $user->profilePicture, $newPicture, 'imageFile', static function (?UserProfilePicture $picture) use ($user): void {
            $user->profilePicture = $picture;
        });

        $this->assertSame([$newPicture->imageName], $this->savedNames($user));
        $this->assertCount(1, $records->getRecords());
        $this->assertSame('Could not delete a stored file', $records->getRecords()[0]->message);
        $this->assertSame('/' . self::FOLDER . '/old.jpg', $records->getRecords()[0]->context['path']);
        $this->assertInstanceOf(UnableToDeleteFile::class, $records->getRecords()[0]->context['exception']);
    }

    private function memberWithPicture(): User
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $user->profilePicture = UserProfilePictureFactory::new()->create(['user' => $user, 'imageName' => 'old.jpg']);
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        self::getContainer()->get('oneup_flysystem.musicall_filesystem')->write(self::FOLDER . '/old.jpg', 'old');

        return $user;
    }

    private function upload(User $user): UserProfilePicture
    {
        $picture = new UserProfilePicture();
        $picture->user = $user;
        $picture->setImageFile(new UploadedFile(self::PICTURE_FIXTURE, 'image-ok.jpeg', 'image/jpeg', null, true));

        return $picture;
    }

    /** @return list<string> */
    private function storedNames(): array
    {
        $names = [];
        foreach ($this->storage->listContents(self::FOLDER, true) as $stored) {
            $names[] = basename($stored->path());
        }
        sort($names);

        return $names;
    }

    /** @return list<string> the member's picture rows, read past the identity map of a manager the failure has closed */
    private function savedNames(User $user): array
    {
        return self::getContainer()->get(Connection::class)->fetchFirstColumn(
            'SELECT p.image_name FROM user_profile_picture p INNER JOIN fos_user u ON u.profile_picture_id = p.id WHERE u.id = :id AND p.user_id = u.id',
            ['id' => $user->id],
        );
    }

    private function replacer(): StoredFileReplacer
    {
        return self::getContainer()->get(StoredFileReplacer::class);
    }
}
