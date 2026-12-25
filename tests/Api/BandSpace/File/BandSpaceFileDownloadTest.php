<?php declare(strict_types=1);

namespace App\Tests\Api\BandSpace\File;

use App\Entity\User;
use App\Enum\BandSpace\MembershipStatus;
use App\Repository\BandSpace\BandSpaceMembershipRepository;
use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Factory\BandSpace\BandSpaceFactory;
use App\Tests\Factory\BandSpace\BandSpaceMembershipFactory;
use App\Tests\Factory\BandSpace\File\BandSpaceFileFactory;
use App\Tests\Factory\BandSpace\File\BandSpaceFileVersionFactory;
use App\Tests\Factory\User\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use League\Flysystem\FilesystemOperator;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Attribute\ResetDatabase;


#[ResetDatabase]
class BandSpaceFileDownloadTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;

    private const string V1_CONTENT = "Hello, MusicAll Files module!\n";
    private const string V2_CONTENT = "Version 2 content — totally different.\n";

    public function test_download_current_version_returns_v2_bytes(): void
    {
        $this->client->disableReboot();
        [$user, $bandSpace, $file, , ] = $this->setupFileWithTwoVersions(currentVersionNumber: 2);

        $this->client->loginUser($user);
        $this->client->request(
            'GET',
            '/api/band_spaces/' . $bandSpace->id . '/files/' . $file->id . '/download',
        );

        $this->assertResponseIsSuccessful();
        $this->assertStringStartsWith('text/plain', (string) $this->client->getResponse()->headers->get('Content-Type'));
        $this->assertStringContainsString(
            'attachment; filename=doc.txt',
            (string) $this->client->getResponse()->headers->get('Content-Disposition'),
        );
        $this->assertSame('nosniff', $this->client->getResponse()->headers->get('X-Content-Type-Options'));
        $this->assertSame('bytes', $this->client->getResponse()->headers->get('Accept-Ranges'));
        $this->assertSame(self::V2_CONTENT, $this->getStreamedBody());
    }

    /**
     * The grace period exists so members can retrieve their files, so the write block introduced for a
     * space pending deletion must never reach the download path.
     */
    public function test_download_still_works_while_the_space_is_pending_deletion(): void
    {
        $this->client->disableReboot();
        [$user, $bandSpace, $file, , ] = $this->setupFileWithTwoVersions(currentVersionNumber: 2);

        $bandSpace->deletionScheduledDatetime = new \DateTimeImmutable('+30 days');
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $this->client->loginUser($user);
        $this->client->request(
            'GET',
            '/api/band_spaces/' . $bandSpace->id . '/files/' . $file->id . '/download',
        );

        $this->assertResponseIsSuccessful();
        $this->assertSame(self::V2_CONTENT, $this->getStreamedBody());
    }

    public function test_download_specific_old_version_returns_v1_bytes(): void
    {
        $this->client->disableReboot();
        [$user, $bandSpace, $file, , ] = $this->setupFileWithTwoVersions(currentVersionNumber: 2);

        $this->client->loginUser($user);
        $this->client->request(
            'GET',
            '/api/band_spaces/' . $bandSpace->id . '/files/' . $file->id . '/versions/1/download',
        );

        $this->assertResponseIsSuccessful();
        $this->assertSame(self::V1_CONTENT, $this->getStreamedBody());
    }

    public function test_download_unknown_version_returns_404(): void
    {
        $this->client->disableReboot();
        [$user, $bandSpace, $file] = $this->setupFileWithTwoVersions(currentVersionNumber: 1);

        $this->client->loginUser($user);
        $this->client->request(
            'GET',
            '/api/band_spaces/' . $bandSpace->id . '/files/' . $file->id . '/versions/99/download',
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/404',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Version 99 introuvable pour ce fichier',
            'status' => 404,
            'type' => '/errors/404',
            'description' => 'Version 99 introuvable pour ce fichier',
        ]);
    }

    public function test_download_not_member_returns_403(): void
    {
        $this->client->disableReboot();
        [, $bandSpace, $file] = $this->setupFileWithTwoVersions(currentVersionNumber: 1);
        $other = UserFactory::new()->asBaseUser()->create(['username' => 'other', 'email' => 'other@test.com']);

        $this->client->loginUser($other);
        $this->client->request(
            'GET',
            '/api/band_spaces/' . $bandSpace->id . '/files/' . $file->id . '/download',
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/403',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => "Tu n'es pas membre de ce Band Space",
            'status' => 403,
            'type' => '/errors/403',
            'description' => "Tu n'es pas membre de ce Band Space",
        ]);
    }

    public function test_download_with_accented_original_name_succeeds(): void
    {
        // Regression (#740): makeDisposition() threw on a non-ASCII fallback
        // filename, so downloading a file whose original name carried an accent
        // (é, è, à, ...) returned HTTP 500 instead of the binary. The fix lives in
        // the shared ::stream(), so this also guards the versioned and public-share
        // download paths.
        $this->client->disableReboot();
        [$user, $bandSpace, $file] = $this->setupFileWithTwoVersions(
            currentVersionNumber: 1,
            originalName: 'Répétition.pdf',
        );

        $this->client->loginUser($user);
        $this->client->request(
            'GET',
            '/api/band_spaces/' . $bandSpace->id . '/files/' . $file->id . '/download',
        );

        $this->assertResponseIsSuccessful();
        // Header stays pure ASCII: an ASCII fallback that keeps the extension,
        // plus the real accented name carried via the RFC 5987 filename*.
        $this->assertSame(
            "attachment; filename=Repetition.pdf; filename*=utf-8''R%C3%A9p%C3%A9tition.pdf",
            (string) $this->client->getResponse()->headers->get('Content-Disposition'),
        );
        $this->assertSame(self::V1_CONTENT, $this->getStreamedBody());
    }

    public function test_a_range_of_the_current_version_streams_only_those_bytes(): void
    {
        // An `<audio>` seeks with a range, and Safari plays nothing without one (#1549).
        $this->client->disableReboot();
        [$user, $bandSpace, $file] = $this->setupFileWithTwoVersions(currentVersionNumber: 1);

        $this->client->loginUser($user);
        $this->client->request(
            'GET',
            '/api/band_spaces/' . $bandSpace->id . '/files/' . $file->id . '/download',
            server: ['HTTP_RANGE' => 'bytes=7-'],
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_PARTIAL_CONTENT);
        $response = $this->client->getResponse();
        $this->assertSame('bytes 7-29/30', $response->headers->get('Content-Range'));
        $this->assertSame('23', $response->headers->get('Content-Length'));
        $this->assertSame('bytes', $response->headers->get('Accept-Ranges'));
        $this->assertSame('MusicAll Files module!' . "\n", $this->getStreamedBody());
    }

    public function test_a_range_of_a_version_streams_only_those_bytes(): void
    {
        // The chat's audio card plays this URL, pinned to the version it was shown with (#1549).
        $this->client->disableReboot();
        [$user, $bandSpace, $file] = $this->setupFileWithTwoVersions(currentVersionNumber: 2);

        $this->client->loginUser($user);
        $this->client->request(
            'GET',
            '/api/band_spaces/' . $bandSpace->id . '/files/' . $file->id . '/versions/1/download',
            server: ['HTTP_RANGE' => 'bytes=0-4'],
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_PARTIAL_CONTENT);
        $this->assertSame('bytes 0-4/30', $this->client->getResponse()->headers->get('Content-Range'));
        $this->assertSame('Hello', $this->getStreamedBody());
    }

    public function test_a_range_past_the_end_answers_416(): void
    {
        $this->client->disableReboot();
        [$user, $bandSpace, $file] = $this->setupFileWithTwoVersions(currentVersionNumber: 1);

        $this->client->loginUser($user);
        $this->client->request(
            'GET',
            '/api/band_spaces/' . $bandSpace->id . '/files/' . $file->id . '/download',
            server: ['HTTP_RANGE' => 'bytes=30-'],
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_REQUESTED_RANGE_NOT_SATISFIABLE);
        $this->assertSame('bytes */30', $this->client->getResponse()->headers->get('Content-Range'));
        $this->assertSame('', $this->getStreamedBody());
    }

    public function test_a_member_resumes_a_download_that_was_cut(): void
    {
        $this->client->disableReboot();
        [$user, $bandSpace, $file, , $v2] = $this->setupFileWithTwoVersions(currentVersionNumber: 2);
        $url = '/api/band_spaces/' . $bandSpace->id . '/files/' . $file->id . '/download';

        $etag = $this->downloadAndGetEtag($user, $url);
        $this->assertMatchesRegularExpression('/^"[0-9a-f]{64}"\z/', $etag);
        $this->assertStringNotContainsString((string) $v2->storagePath, $etag);

        $this->resumeFromByte10($user, $url, $etag);

        $this->assertResponseStatusCodeSame(Response::HTTP_PARTIAL_CONTENT);
        $response = $this->client->getResponse();
        $this->assertSame('bytes 10-40/41', $response->headers->get('Content-Range'));
        $this->assertSame($etag, $response->headers->get('ETag'));
        $this->assertSame(substr(self::V2_CONTENT, 10), $this->getStreamedBody());
    }

    public function test_a_download_cut_before_a_new_version_starts_again_with_the_new_file(): void
    {
        $this->client->disableReboot();
        [$user, $bandSpace, $file, , $v2] = $this->setupFileWithTwoVersions(currentVersionNumber: 1);
        $url = '/api/band_spaces/' . $bandSpace->id . '/files/' . $file->id . '/download';

        $etag = $this->downloadAndGetEtag($user, $url);

        $file->currentVersion = $v2;
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $this->resumeFromByte10($user, $url, $etag);

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $this->assertNotSame($etag, $this->client->getResponse()->headers->get('ETag'));
        $this->assertSame(self::V2_CONTENT, $this->getStreamedBody());
    }

    public function test_a_download_is_not_resumed_by_someone_who_left_the_band(): void
    {
        $this->client->disableReboot();
        [$user, $bandSpace, $file] = $this->setupFileWithTwoVersions(currentVersionNumber: 1);
        $url = '/api/band_spaces/' . $bandSpace->id . '/files/' . $file->id . '/download';

        $etag = $this->downloadAndGetEtag($user, $url);

        $membership = self::getContainer()->get(BandSpaceMembershipRepository::class)->findMembership($bandSpace, $user);
        $this->assertNotNull($membership);
        $membership->status = MembershipStatus::Left;
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $this->resumeFromByte10($user, $url, $etag);

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/403',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => "Tu n'es pas membre de ce Band Space",
            'status' => 403,
            'type' => '/errors/403',
            'description' => "Tu n'es pas membre de ce Band Space",
        ]);
    }

    private function downloadAndGetEtag(User $user, string $url): string
    {
        $this->client->loginUser($user);
        $this->client->request('GET', $url);
        $this->assertResponseIsSuccessful();

        return (string) $this->client->getResponse()->headers->get('ETag');
    }

    private function resumeFromByte10(User $user, string $url, string $etag): void
    {
        // A Bearer, because loginUser() only signs in the first request of a test.
        $jwt = self::getContainer()->get(JWTTokenManagerInterface::class)->create($user);
        $this->client->request('GET', $url, server: [
            'HTTP_AUTHORIZATION' => 'Bearer ' . $jwt,
            'HTTP_RANGE' => 'bytes=10-',
            'HTTP_IF_RANGE' => $etag,
        ]);
    }

    /**
     * @return array{0: object, 1: object, 2: object, 3: object, 4: object}  user, bandSpace, file, v1, v2 (proxies)
     */
    private function setupFileWithTwoVersions(int $currentVersionNumber, string $originalName = 'doc.txt'): array
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $file = BandSpaceFileFactory::new([
            'bandSpace' => $bandSpace,
            'createdBy' => $user,
            'originalName' => $originalName,
        ])->create();

        $v1StoragePath = 'test-v1-' . bin2hex(random_bytes(4)) . '.txt';
        $v2StoragePath = 'test-v2-' . bin2hex(random_bytes(4)) . '.txt';

        $v1 = BandSpaceFileVersionFactory::new([
            'bandSpaceFile' => $file,
            'versionNumber' => 1,
            'createdBy' => $user,
            'mimeType' => 'text/plain',
            'size' => strlen(self::V1_CONTENT),
            'storagePath' => $v1StoragePath,
        ])->create();
        $v2 = BandSpaceFileVersionFactory::new([
            'bandSpaceFile' => $file,
            'versionNumber' => 2,
            'createdBy' => $user,
            'mimeType' => 'text/plain',
            'size' => strlen(self::V2_CONTENT),
            'storagePath' => $v2StoragePath,
        ])->create();

        $file->currentVersion = $currentVersionNumber === 2 ? $v2 : $v1;
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        /** @var FilesystemOperator $fs */
        $fs = self::getContainer()->get('oneup_flysystem.musicall_filesystem');
        $bandSpaceId = $bandSpace->id;
        $fs->write('/band_space_files/' . $bandSpaceId . '/' . $v1StoragePath, self::V1_CONTENT);
        $fs->write('/band_space_files/' . $bandSpaceId . '/' . $v2StoragePath, self::V2_CONTENT);

        return [$user, $bandSpace, $file, $v1, $v2];
    }

    private function getStreamedBody(): string
    {
        return $this->client->getInternalResponse()->getContent();
    }
}
