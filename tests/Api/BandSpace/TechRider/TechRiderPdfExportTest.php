<?php declare(strict_types=1);

namespace App\Tests\Api\BandSpace\TechRider;

use App\Entity\BandSpace\BandSpace;
use App\Entity\BandSpace\TechRider;
use App\Enum\BandSpace\TechRiderBacklineProvider;
use App\Enum\BandSpace\TechRiderColour;
use App\Enum\BandSpace\TechRiderItemType;
use App\Enum\BandSpace\TechRiderLanguage;
use App\Enum\BandSpace\TechRiderPatchDirection;
use App\Repository\BandSpace\TechRiderRepository;
use App\Service\BandSpace\TechRider\TechRiderPdfRenderer;
use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Double\RecordingGotenbergClient;
use App\Tests\Factory\BandSpace\BandSpaceFactory;
use App\Tests\Factory\BandSpace\BandSpaceMembershipFactory;
use App\Tests\Factory\BandSpace\File\BandSpaceFileFactory;
use App\Tests\Factory\BandSpace\File\BandSpaceFileVersionFactory;
use App\Tests\Factory\BandSpace\TechRiderBacklineRowFactory;
use App\Tests\Factory\BandSpace\TechRiderFactory;
use App\Tests\Factory\BandSpace\TechRiderItemFactory;
use App\Tests\Factory\BandSpace\TechRiderPatchRowFactory;
use App\Tests\Factory\User\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Sensiolabs\GotenbergBundle\Exception\ClientException;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Contracts\Translation\TranslatorInterface;
use Zenstruck\Foundry\Attribute\ResetDatabase;

/**
 * The export, asserted on what it sends rather than on opaque PDF bytes.
 *
 * The segment pipeline is the part worth pinning here: a rider with no attachment must cost one
 * request, and a PDF attachment must split the document into three calls ending in a merge. Whether
 * the result is a readable document is a question only Chromium can answer, and that lives in
 * TechRiderPdfRenderTest.
 */
#[ResetDatabase]
class TechRiderPdfExportTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;
    use ClockSensitiveTrait;

    private const string MERGE_ENDPOINT = '/forms/pdfengines/merge';
    private const string HTML_ENDPOINT = '/forms/chromium/convert/html';

    public function test_a_member_downloads_the_rider_as_a_pdf(): void
    {
        [$user, $bandSpace, $rider] = $this->seed();

        $this->client->loginUser($user);
        $this->client->request('GET', $this->url($bandSpace, $rider));

        $this->assertResponseIsSuccessful();
        $response = $this->client->getResponse();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertSame(
            "attachment; filename=Fiche-technique.pdf; filename*=utf-8''Fiche%20technique.pdf",
            (string) $response->headers->get('Content-Disposition'),
        );
        $this->assertStringStartsWith('%PDF-', (string) $response->getContent());
    }

    /** #731 again, and worth its own case because a rider is named by a French band. */
    public function test_an_accented_rider_name_keeps_the_header_ascii(): void
    {
        [$user, $bandSpace, $rider] = $this->seed(name: 'Fiche générale');

        $this->client->loginUser($user);
        $this->client->request('GET', $this->url($bandSpace, $rider));

        $this->assertResponseIsSuccessful();
        $this->assertSame(
            "attachment; filename=Fiche-generale.pdf; filename*=utf-8''Fiche%20g%C3%A9n%C3%A9rale.pdf",
            (string) $this->client->getResponse()->headers->get('Content-Disposition'),
        );
    }

    /** Matching GET /tech_riders/{id} and the setlist policy: last year's rider is a thing you send. */
    public function test_an_archived_rider_is_still_exportable(): void
    {
        [$user, $bandSpace, $rider] = $this->seed(archived: true);

        $this->client->loginUser($user);
        $this->client->request('GET', $this->url($bandSpace, $rider));

        $this->assertResponseIsSuccessful();
    }

    public function test_a_rider_of_another_band_is_not_found(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $mine = BandSpaceFactory::new()->create();
        $other = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $mine, 'user' => $user])->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $other, 'user' => $user])->create();
        $rider = TechRiderFactory::new(['bandSpace' => $other])->create();

        $this->client->loginUser($user);
        $this->client->request('GET', $this->url($mine, $rider));

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/404',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Tech rider introuvable',
            'status' => 404,
            'type' => '/errors/404',
            'description' => 'Tech rider introuvable',
        ]);
    }

    public function test_a_non_member_is_refused(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        $rider = TechRiderFactory::new(['bandSpace' => $bandSpace])->create();

        $this->client->loginUser($user);
        $this->client->request('GET', $this->url($bandSpace, $rider));

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    // ------------------------------------------------------------------ the rate limit (#1097)

    /** The live preview calls this export on its own, so past the limit Gotenberg is not even asked. */
    public function test_a_member_past_the_limit_is_refused_before_any_render(): void
    {
        [$user, $bandSpace, $rider] = $this->seed();
        self::getContainer()->get('limiter.tech_rider_pdf')->create($user->id)->consume(40);

        $this->client->loginUser($user);
        $this->client->request('GET', $this->url($bandSpace, $rider));

        $this->assertResponseStatusCodeSame(Response::HTTP_TOO_MANY_REQUESTS);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/429',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Rate Limit Exceeded',
            'status' => 429,
            'type' => '/errors/429',
            'description' => 'Rate Limit Exceeded',
        ]);
        $this->assertSame([], self::getContainer()->get(RecordingGotenbergClient::class)->calls());
    }

    /** The access check comes first: an outsider learns nothing from the limiter. */
    public function test_an_outsider_past_the_limit_is_still_refused_as_an_outsider(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        $rider = TechRiderFactory::new(['bandSpace' => $bandSpace])->create();
        self::getContainer()->get('limiter.tech_rider_pdf')->create($user->id)->consume(40);

        $this->client->loginUser($user);
        $this->client->request('GET', $this->url($bandSpace, $rider));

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

    /** One limiter per export: a member who spent the setlist budget still gets the rider. */
    public function test_another_export_spent_does_not_block_the_rider(): void
    {
        [$user, $bandSpace, $rider] = $this->seed();
        self::getContainer()->get('limiter.setlist_pdf')->create($user->id)->consume(20);

        $this->client->loginUser($user);
        $this->client->request('GET', $this->url($bandSpace, $rider));

        $this->assertResponseIsSuccessful();
        $this->assertStringStartsWith('%PDF-', (string) $this->client->getResponse()->getContent());
    }

    /**
     * New failure mode: the rider used to be data, and is now a call to a service. A dependency being
     * down is a 502, not the 500 an uncaught transport error would produce. The detail is deliberately
     * generic, because API Platform blanks the message on any 5xx outside debug.
     */
    public function test_an_unreachable_renderer_is_a_502(): void
    {
        [$user, $bandSpace, $rider] = $this->seed();
        self::getContainer()->get(RecordingGotenbergClient::class)->failWith(
            new ClientException('Could not resolve host: gotenberg.musicall'),
        );

        $this->client->loginUser($user);
        $this->client->request('GET', $this->url($bandSpace, $rider));

        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_GATEWAY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/502',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Internal Server Error',
            'status' => 502,
            'type' => '/errors/502',
            'description' => 'Internal Server Error',
        ]);
    }

    /** API Platform blanks a 5xx detail outside debug, so the message is asserted on the exception. */
    public function test_an_unreachable_renderer_message_is_translated(): void
    {
        [, $bandSpace, $rider] = $this->seed();
        self::getContainer()->get(RecordingGotenbergClient::class)->failWith(
            new ClientException('Could not resolve host: gotenberg.musicall'),
        );

        try {
            $this->render($bandSpace, $rider);
            self::fail('The render should have failed.');
        } catch (HttpException $exception) {
            $translator = self::getContainer()->get(TranslatorInterface::class);
            $this->assertSame(Response::HTTP_BAD_GATEWAY, $exception->getStatusCode());
            $this->assertSame(
                'Le service de génération PDF est momentanément indisponible. Réessaie.',
                $translator->trans($exception->getMessage(), [], null, 'fr'),
            );
            $this->assertSame(
                'The PDF generation service is temporarily unavailable. Please try again.',
                $translator->trans($exception->getMessage(), [], null, 'en'),
            );
        }
    }

    // ------------------------------------------------------------------ the segment pipeline

    /** The ordinary rider. One request, no merge, and the whole document in a single render. */
    public function test_a_rider_without_a_pdf_attachment_costs_one_request(): void
    {
        [, $bandSpace, $rider] = $this->seed();
        $this->addTextItem($rider, 'Accueil', 0);

        $gotenberg = $this->render($bandSpace, $rider);

        $this->assertCount(1, $gotenberg->calls());
        $this->assertSame(self::HTML_ENDPOINT, $gotenberg->lastCall()['endpoint']);
    }

    /**
     * A PDF attachment cannot share a page with rider content, so the document splits around it: the
     * items before, the attachment, the items after, then one merge.
     */
    public function test_a_pdf_attachment_splits_the_document_and_merges(): void
    {
        [$user, $bandSpace, $rider] = $this->seed();
        $this->addTextItem($rider, 'Avant', 0);
        $this->addPdfAttachment($user, $bandSpace, $rider, position: 1);
        $this->addTextItem($rider, 'Après', 2);

        $gotenberg = $this->render($bandSpace, $rider);
        $calls = $gotenberg->calls();

        $this->assertCount(3, $calls, 'Two HTML segments and the merge');
        $this->assertSame(self::HTML_ENDPOINT, $calls[0]['endpoint']);
        $this->assertSame(self::HTML_ENDPOINT, $calls[1]['endpoint']);
        $this->assertSame(self::MERGE_ENDPOINT, $calls[2]['endpoint']);

        // The header belongs to the first segment only, and the split really is around the attachment.
        $this->assertStringContainsString('Avant', $calls[0]['documents']['index.html']);
        $this->assertStringNotContainsString('Après', $calls[0]['documents']['index.html']);
        $this->assertStringContainsString('Après', $calls[1]['documents']['index.html']);
        $this->assertStringNotContainsString('Avant', $calls[1]['documents']['index.html']);
        $this->assertStringContainsString('class="rider-header"', $calls[0]['documents']['index.html']);
        $this->assertStringNotContainsString('class="rider-header"', $calls[1]['documents']['index.html']);
        // Gotenberg numbers each render on its own, so numbers would restart after the attachment.
        $this->assertStringNotContainsString('pageNumber', $calls[0]['documents']['footer.html']);

        /**
         * Gotenberg merges in alphabetical order of filename rather than in the order the files are
         * sent, so the ordinal prefix is the only thing keeping the composed order. Without it an
         * attachment called "Plan de salle.pdf" sorts ahead of the cover page, and the merge still
         * succeeds with the right page count, which is why this is asserted rather than assumed.
         */
        $merged = array_keys($calls[2]['assets']);
        $this->assertSame(['00.pdf', '01.pdf', '02.pdf'], $merged);
    }

    #[DataProvider('degradedAttachmentProvider')]
    public function test_an_unusable_attachment_is_named_rather_than_dropped(string $case, string $expected): void
    {
        [$user, $bandSpace, $rider] = $this->seed();
        $this->addPdfAttachment($user, $bandSpace, $rider, position: 0, degrade: $case);

        $gotenberg = $this->render($bandSpace, $rider);

        // No split and no merge: there is nothing to splice in.
        $this->assertCount(1, $gotenberg->calls());
        $this->assertStringContainsString($expected, $gotenberg->lastCall()['documents']['index.html']);
    }

    /**
     * A rider that silently drops an attachment is worse than one that admits it, so every refusal
     * prints the file's name and the reason instead of throwing.
     *
     * The expectations deliberately avoid apostrophes: this asserts on rendered markup, where Twig
     * has already turned every one of them into `&#039;`.
     *
     * @return iterable<string, array{string, string}>
     */
    public static function degradedAttachmentProvider(): iterable
    {
        yield 'the file was trashed' => ['archived', 'supprimé de'];
        yield 'the version is gone' => ['no-version', 'Aucune version disponible'];
        yield 'the type is no longer usable' => ['bad-mime', 'ne peut pas être inclus'];
        yield 'it is larger than the cap' => ['huge', 'trop volumineux'];
        yield 'the object is missing from storage' => ['missing-bytes', 'introuvable dans le stockage'];
        yield 'it is not really a pdf' => ['not-a-pdf', 'pas un PDF valide'];
        yield 'it is password protected' => ['encrypted', 'protégé par un mot de passe'];
    }

    /** A refusal is printed in the rider's language, its size written as that language writes it (#1498). */
    public function test_an_english_rider_names_an_unusable_attachment_in_english(): void
    {
        [$user, $bandSpace, $rider] = $this->seed(language: TechRiderLanguage::English);
        $this->addPdfAttachment($user, $bandSpace, $rider, position: 0, degrade: 'huge');

        $html = $this->render($bandSpace, $rider)->lastCall()['documents']['index.html'];

        $this->assertStringContainsString('File too large to be included (400.0 MB). Send it separately.', $html);
        $this->assertStringNotContainsString('volumineux', $html);
    }

    /**
     * Patch rows sort by direction **then** position. Position restarts per direction, so on its own
     * it is not a total order: sorted by position alone the two tables interleave, and the seeding
     * below is deliberately arranged so that bug would show.
     */
    public function test_patch_rows_are_grouped_by_direction_and_ordered_within_it(): void
    {
        [, $bandSpace, $rider] = $this->seed();
        $item = TechRiderItemFactory::new([
            'techRider' => $rider,
            'type' => TechRiderItemType::PatchList,
            'title' => 'Patch list',
            'position' => 0,
        ])->create();

        // Interleaved on purpose, and both directions restart at position 0.
        foreach ([
            [TechRiderPatchDirection::Output, 0, 'SORTIE UNE'],
            [TechRiderPatchDirection::Input, 1, 'ENTREE DEUX'],
            [TechRiderPatchDirection::Output, 1, 'SORTIE DEUX'],
            [TechRiderPatchDirection::Input, 0, 'ENTREE UNE'],
        ] as $index => [$direction, $position, $name]) {
            TechRiderPatchRowFactory::new([
                'item' => $item, 'direction' => $direction, 'channel' => $index + 1,
                'name' => $name, 'position' => $position, 'colour' => TechRiderColour::Red,
            ])->create();
        }

        $html = $this->render($bandSpace, $rider)->lastCall()['documents']['index.html'];

        // Every input before every output, and each in its own position order.
        $this->assertLessThan(strpos($html, 'ENTREE DEUX'), strpos($html, 'ENTREE UNE'));
        $this->assertLessThan(strpos($html, 'SORTIE UNE'), strpos($html, 'ENTREE DEUX'));
        $this->assertLessThan(strpos($html, 'SORTIE DEUX'), strpos($html, 'SORTIE UNE'));
        // The palette reaches the page as a swatch rather than as a colour name alone.
        $this->assertStringContainsString(TechRiderColour::Red->hex(), $html);
    }

    /**
     * The editor and the PDF name the patch list the same way (#1089). The PDF used to print
     * « Sorties » and « Destination / Type » for columns the editor called « Retours » and « Micro ».
     */
    public function test_both_patch_tables_use_the_editor_column_names(): void
    {
        [, $bandSpace, $rider] = $this->seed();
        $item = TechRiderItemFactory::new([
            'techRider' => $rider,
            'type' => TechRiderItemType::PatchList,
            'title' => 'Patch list',
            'position' => 0,
        ])->create();
        foreach ([TechRiderPatchDirection::Input, TechRiderPatchDirection::Output] as $direction) {
            TechRiderPatchRowFactory::new(['item' => $item, 'direction' => $direction, 'channel' => 1, 'position' => 0])->create();
        }

        $html = $this->render($bandSpace, $rider)->lastCall()['documents']['index.html'];

        $this->assertStringContainsString('<p class="patch-caption">Entrées</p>', $html);
        $this->assertStringContainsString('<p class="patch-caption">Retours</p>', $html);
        $this->assertSame(2, preg_match_all(
            '#<th class="num">Canal</th>\s*<th>Nom</th>\s*<th>Micro</th>\s*<th>Routage</th>\s*<th>Couleur</th>#',
            $html,
        ));
        $this->assertStringNotContainsString('Sorties', $html);
        $this->assertStringNotContainsString('Destination', $html);
    }

    /**
     * The venue reads which input needs a stand and phantom power (#1489), in the editor's order. 48V
     * is blank on a row that does not need it, so the rows that do stand out.
     */
    public function test_an_input_table_prints_the_stand_and_48v_its_rows_use(): void
    {
        [, $bandSpace, $rider] = $this->seed();
        $item = $this->addPatchList($rider);
        TechRiderPatchRowFactory::new([
            'item' => $item, 'direction' => TechRiderPatchDirection::Input, 'channel' => 1, 'position' => 0,
            'name' => 'OH L', 'microphone' => 'KM184', 'stand' => 'Grand pied perche', 'phantomPower' => true, 'routing' => 'Split A1',
        ])->create();
        TechRiderPatchRowFactory::new([
            'item' => $item, 'direction' => TechRiderPatchDirection::Input, 'channel' => 2, 'position' => 1,
            'name' => 'KICK', 'microphone' => 'Beta 91', 'routing' => 'Split A2',
        ])->create();

        $html = $this->render($bandSpace, $rider)->lastCall()['documents']['index.html'];

        $this->assertMatchesRegularExpression(
            '#<th class="num">Canal</th>\s*<th>Nom</th>\s*<th>Micro</th>\s*<th>Pied</th>\s*<th class="flag">48V</th>\s*<th>Routage</th>\s*<th>Couleur</th>#',
            $html,
        );
        $this->assertMatchesRegularExpression(
            '#<td class="num">1</td>\s*<td>OH L</td>\s*<td>KM184</td>\s*<td>Grand pied perche</td>\s*<td class="flag">48V</td>\s*<td>Split A1</td>'
            . '.*<td class="num">2</td>\s*<td>KICK</td>\s*<td>Beta 91</td>\s*<td>—</td>\s*<td class="flag"></td>\s*<td>Split A2</td>#s',
            $html,
        );
    }

    /** « Pied » and « 48V » each print on their own condition: phantom power alone adds no stand column. */
    public function test_an_input_table_with_48v_and_no_stand_prints_no_stand_column(): void
    {
        [, $bandSpace, $rider] = $this->seed();
        $item = $this->addPatchList($rider);
        TechRiderPatchRowFactory::new([
            'item' => $item, 'direction' => TechRiderPatchDirection::Input, 'channel' => 1, 'position' => 0, 'phantomPower' => true,
        ])->create();

        $html = $this->render($bandSpace, $rider)->lastCall()['documents']['index.html'];

        $this->assertMatchesRegularExpression(
            '#<th class="num">Canal</th>\s*<th>Nom</th>\s*<th>Micro</th>\s*<th class="flag">48V</th>\s*<th>Routage</th>\s*<th>Couleur</th>\s*</tr>#',
            $html,
        );
    }

    /** A stand alone adds no 48V column. */
    public function test_an_input_table_with_a_stand_and_no_48v_prints_no_48v_column(): void
    {
        [, $bandSpace, $rider] = $this->seed();
        $item = $this->addPatchList($rider);
        TechRiderPatchRowFactory::new([
            'item' => $item, 'direction' => TechRiderPatchDirection::Input, 'channel' => 1, 'position' => 0, 'stand' => 'Petit pied perche',
        ])->create();

        $html = $this->render($bandSpace, $rider)->lastCall()['documents']['index.html'];

        $this->assertMatchesRegularExpression(
            '#<th class="num">Canal</th>\s*<th>Nom</th>\s*<th>Micro</th>\s*<th>Pied</th>\s*<th>Routage</th>\s*<th>Couleur</th>\s*</tr>#',
            $html,
        );
    }

    /** The venue reads which monitor each mix goes to (#1489). */
    public function test_an_output_table_prints_the_monitor_type_its_rows_use(): void
    {
        [, $bandSpace, $rider] = $this->seed();
        $item = $this->addPatchList($rider);
        TechRiderPatchRowFactory::new([
            'item' => $item, 'direction' => TechRiderPatchDirection::Output, 'channel' => 1, 'position' => 0,
            'name' => 'RETOUR CHANT', 'monitorType' => 'In-ear HF stéréo', 'routing' => 'Aux 1',
        ])->create();

        $html = $this->render($bandSpace, $rider)->lastCall()['documents']['index.html'];

        $this->assertMatchesRegularExpression(
            '#<th class="num">Canal</th>\s*<th>Nom</th>\s*<th>Micro</th>\s*<th>Type</th>\s*<th>Routage</th>\s*<th>Couleur</th>#',
            $html,
        );
        $this->assertMatchesRegularExpression(
            '#<td class="num">1</td>\s*<td>RETOUR CHANT</td>\s*<td>—</td>\s*<td>In-ear HF stéréo</td>\s*<td>Aux 1</td>#',
            $html,
        );
    }

    /** Each table decides its own columns: the inputs' stand and 48V leave the outputs table as it was. */
    public function test_the_inputs_columns_stay_out_of_the_outputs_table(): void
    {
        [, $bandSpace, $rider] = $this->seed();
        $item = $this->addPatchList($rider);
        TechRiderPatchRowFactory::new([
            'item' => $item, 'direction' => TechRiderPatchDirection::Input, 'channel' => 1, 'position' => 0,
            'stand' => 'Petit pied perche', 'phantomPower' => true,
        ])->create();
        TechRiderPatchRowFactory::new(['item' => $item, 'direction' => TechRiderPatchDirection::Output, 'channel' => 1, 'position' => 0])->create();

        [$inputs, $outputs] = $this->patchTables($this->render($bandSpace, $rider)->lastCall()['documents']['index.html']);

        $this->assertStringContainsString('<th>Pied</th>', $inputs);
        $this->assertMatchesRegularExpression(
            '#<th class="num">Canal</th>\s*<th>Nom</th>\s*<th>Micro</th>\s*<th>Routage</th>\s*<th>Couleur</th>\s*</tr>#',
            $outputs,
        );
    }

    /**
     * The API stores a stand, 48V or monitor on a row of either direction, but each belongs to one
     * table only: a value on a row of the other direction prints nowhere.
     */
    public function test_a_column_of_the_other_direction_prints_in_neither_table(): void
    {
        [, $bandSpace, $rider] = $this->seed();
        $item = $this->addPatchList($rider);
        TechRiderPatchRowFactory::new([
            'item' => $item, 'direction' => TechRiderPatchDirection::Input, 'channel' => 1, 'position' => 0,
            'monitorType' => 'Wedge 12',
        ])->create();
        TechRiderPatchRowFactory::new([
            'item' => $item, 'direction' => TechRiderPatchDirection::Output, 'channel' => 1, 'position' => 0,
            'stand' => 'Petit pied perche', 'phantomPower' => true,
        ])->create();

        $html = $this->render($bandSpace, $rider)->lastCall()['documents']['index.html'];

        $this->assertSame(2, preg_match_all(
            '#<th class="num">Canal</th>\s*<th>Nom</th>\s*<th>Micro</th>\s*<th>Routage</th>\s*<th>Couleur</th>\s*</tr>#',
            $html,
        ));
        $this->assertStringNotContainsString('Wedge 12', $html);
        $this->assertStringNotContainsString('Petit pied perche', $html);
    }

    /**
     * An input without a name or a microphone is what the readiness card warns about (#1100), so the
     * venue reads « à préciser » there. An output, and the other columns, keep the empty mark.
     */
    public function test_an_input_without_a_microphone_prints_to_be_specified_and_an_output_does_not(): void
    {
        [, $bandSpace, $rider] = $this->seed();
        $item = $this->addPatchList($rider);
        TechRiderPatchRowFactory::new([
            'item' => $item, 'direction' => TechRiderPatchDirection::Input, 'channel' => 1, 'position' => 0, 'name' => 'CHANT',
        ])->create();
        TechRiderPatchRowFactory::new([
            'item' => $item, 'direction' => TechRiderPatchDirection::Input, 'channel' => 2, 'position' => 1, 'microphone' => 'SM58',
        ])->create();
        TechRiderPatchRowFactory::new([
            'item' => $item, 'direction' => TechRiderPatchDirection::Output, 'channel' => 1, 'position' => 0, 'name' => 'RETOUR CHANT',
        ])->create();

        [$inputs, $outputs] = $this->patchTables($this->render($bandSpace, $rider)->lastCall()['documents']['index.html']);

        $this->assertMatchesRegularExpression(
            '#<td class="num">1</td>\s*<td>CHANT</td>\s*<td class="to-specify">à préciser</td>\s*<td>\x{2014}</td>\s*<td>\s*\x{2014}\s*</td>'
            . '.*<td class="num">2</td>\s*<td class="to-specify">à préciser</td>\s*<td>SM58</td>\s*<td>\x{2014}</td>#su',
            $inputs,
        );
        $this->assertMatchesRegularExpression(
            '#<td class="num">1</td>\s*<td>RETOUR CHANT</td>\s*<td>\x{2014}</td>\s*<td>\x{2014}</td>\s*<td>\s*\x{2014}\s*</td>#u',
            $outputs,
        );
        $this->assertStringNotContainsString('à préciser', $outputs);
    }

    /**
     * The card trims with JavaScript's trim(), which strips a non-breaking space the server's trim
     * keeps, so a name made of one is « à préciser » on both.
     */
    public function test_an_input_named_with_a_non_breaking_space_prints_to_be_specified(): void
    {
        [, $bandSpace, $rider] = $this->seed();
        $item = $this->addPatchList($rider);
        TechRiderPatchRowFactory::new([
            'item' => $item, 'direction' => TechRiderPatchDirection::Input, 'channel' => 1, 'position' => 0,
            'name' => "\u{A0}", 'microphone' => 'SM58',
        ])->create();

        $html = $this->render($bandSpace, $rider)->lastCall()['documents']['index.html'];

        $this->assertMatchesRegularExpression(
            '#<td class="num">1</td>\s*<td class="to-specify">à préciser</td>\s*<td>SM58</td>#',
            $html,
        );
    }

    /** The backline prints as a table, each line saying who brings it (#1467). */
    public function test_a_backline_prints_its_rows_and_who_provides_each(): void
    {
        [, $bandSpace, $rider] = $this->seed();
        $item = TechRiderItemFactory::new([
            'techRider' => $rider,
            'type' => TechRiderItemType::Backline,
            'title' => 'Backline',
            'position' => 0,
        ])->create();
        TechRiderBacklineRowFactory::new(['item' => $item, 'name' => 'Tapis de batterie', 'position' => 1])->create();
        TechRiderBacklineRowFactory::new([
            'item' => $item,
            'name' => 'Ampli basse',
            'quantity' => 2,
            'providedBy' => TechRiderBacklineProvider::Band,
            'note' => 'Ampeg SVT',
            'position' => 0,
        ])->create();

        $html = $this->render($bandSpace, $rider)->lastCall()['documents']['index.html'];

        $this->assertMatchesRegularExpression(
            '#<th class="num">Qté</th>\s*<th>Désignation</th>\s*<th>Fourni par</th>\s*<th>Note</th>#',
            $html,
        );
        // In position order, each line naming its provider rather than the stored value.
        $this->assertMatchesRegularExpression(
            '#<td class="num">2</td>\s*<td>Ampli basse</td>\s*<td>Le groupe</td>\s*<td>Ampeg SVT</td>'
            . '.*<td class="num">1</td>\s*<td>Tapis de batterie</td>\s*<td>L&\#039;organisateur</td>\s*<td></td>#s',
            $html,
        );
    }

    /** A backline with no line is left out, like every other empty section (#1090). */
    public function test_an_empty_backline_is_left_out(): void
    {
        [, $bandSpace, $rider] = $this->seed();
        $this->addTextItem($rider, 'Catering', 0);
        TechRiderItemFactory::new(['techRider' => $rider, 'type' => TechRiderItemType::Backline, 'title' => 'Backline', 'position' => 1])->create();

        $html = $this->render($bandSpace, $rider)->lastCall()['documents']['index.html'];

        $this->assertStringContainsString('Catering', $html);
        $this->assertStringNotContainsString('Backline', $html);
    }

    /** A backline taken out of the PDF stays out with its rows, however full it is (#1467). */
    public function test_an_excluded_backline_is_left_out(): void
    {
        [, $bandSpace, $rider] = $this->seed();
        $this->addTextItem($rider, 'Catering', 0);
        $item = TechRiderItemFactory::new([
            'techRider' => $rider,
            'type' => TechRiderItemType::Backline,
            'title' => 'Backline',
            'position' => 1,
            'isIncluded' => false,
        ])->create();
        TechRiderBacklineRowFactory::new(['item' => $item, 'name' => 'Ampli basse', 'position' => 0])->create();

        $html = $this->render($bandSpace, $rider)->lastCall()['documents']['index.html'];

        $this->assertStringContainsString('Catering', $html);
        $this->assertStringNotContainsString('Backline', $html);
        $this->assertStringNotContainsString('Ampli basse', $html);
    }

    /** A stereo pair prints both of its channels, as a console labels it (#1099). */
    public function test_a_stereo_row_prints_both_channels(): void
    {
        [, $bandSpace, $rider] = $this->seed();
        $item = TechRiderItemFactory::new([
            'techRider' => $rider,
            'type' => TechRiderItemType::PatchList,
            'title' => 'Patch list',
            'position' => 0,
        ])->create();
        TechRiderPatchRowFactory::new(['item' => $item, 'direction' => TechRiderPatchDirection::Input, 'channel' => 8, 'stereo' => true, 'name' => 'CLAVIER', 'position' => 0])->create();
        TechRiderPatchRowFactory::new(['item' => $item, 'direction' => TechRiderPatchDirection::Input, 'channel' => 10, 'name' => 'CHANT', 'position' => 1])->create();

        $html = $this->render($bandSpace, $rider)->lastCall()['documents']['index.html'];

        $this->assertStringContainsString('<td class="num">8-9</td>', $html);
        $this->assertStringContainsString('<td class="num">10</td>', $html);
    }

    /**
     * The rider goes to a venue, so an address that was not opted in must not be on it. The flag is
     * stored per item and the roster is read live, which makes this the one place the two meet.
     */
    #[DataProvider('emailVisibilityProvider')]
    public function test_member_emails_appear_only_when_the_item_asks_for_them(bool $showEmails): void
    {
        $user = UserFactory::new()->asBaseUser()->create(['email' => 'regie@musicall.test']);
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new([
            'bandSpace' => $bandSpace, 'user' => $user, 'stageName' => 'Jérémy', 'showEmailOnRiders' => true,
        ])->create();
        $rider = TechRiderFactory::new(['bandSpace' => $bandSpace, 'name' => 'Fiche technique'])->create();

        TechRiderItemFactory::new([
            'techRider' => $rider,
            'type' => TechRiderItemType::Contacts,
            'title' => 'Contacts',
            'position' => 0,
            'content' => ['showEmails' => $showEmails, 'note' => ['type' => 'doc', 'content' => [
                ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'NOTE DU GROUPE']]],
            ]]],
        ])->create();

        $html = $this->render($bandSpace, $rider)->lastCall()['documents']['index.html'];

        // The roster line and the note are there either way; only the address is gated.
        $this->assertStringContainsString('Jérémy', $html);
        $this->assertStringContainsString('NOTE DU GROUPE', $html);

        if ($showEmails) {
            $this->assertStringContainsString('regie@musicall.test', $html);
        } else {
            $this->assertStringNotContainsString('regie@musicall.test', $html);
        }
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function emailVisibilityProvider(): iterable
    {
        yield 'opted in' => [true];
        yield 'not opted in' => [false];
    }

    /**
     * Gotenberg serves an uploaded file by its basename, so each icon's light fill travels once
     * however many elements use it, and so does its ink in each colour it prints in.
     */
    public function test_a_stage_plot_uploads_each_fill_and_each_ink_once(): void
    {
        [, $bandSpace, $rider] = $this->seed();
        $this->seedStagePlot($rider, ['version' => 1, 'stage' => ['aspect_ratio' => 1.4, 'width' => 10], 'elements' => [
            ['id' => 'a', 'icon' => 'guitar_amp', 'x' => 0.2, 'y' => 0.3],
            ['id' => 'b', 'icon' => 'guitar_amp', 'x' => 0.8, 'y' => 0.3],
            ['id' => 'c', 'icon' => 'drum_kit', 'x' => 0.5, 'y' => 0.3],
        ]]);

        $call = $this->render($bandSpace, $rider)->lastCall();
        $html = $call['documents']['index.html'];

        $this->assertSame(
            ['drum_kit-ink-23272e.png', 'drum_kit.webp', 'guitar_amp-ink-23272e.png', 'guitar_amp.webp'],
            $this->stagePlotAssets($call['assets']),
        );
        $this->assertStringEndsWith('/plan/light/guitar_amp.webp', $call['assets']['guitar_amp.webp']);
        $this->assertStringEndsWith('/stage_plot_ink/guitar_amp-ink-23272e.png', $call['assets']['guitar_amp-ink-23272e.png']);
        $this->assertSame(2, substr_count($html, '<img src="guitar_amp-ink-23272e.png" alt="">'));
    }

    /**
     * At real scale: a 10 m stage across the page's 182 mm is 18.2 mm a metre, so the 2 m by 1.8 m
     * kit is 36.4 mm by 32.76 mm, and the scale bar takes the longest round length under 40 mm.
     */
    public function test_an_element_is_drawn_at_its_real_size_beside_a_scale_bar(): void
    {
        [, $bandSpace, $rider] = $this->seed();
        $this->seedStagePlot($rider, ['version' => 1, 'stage' => ['aspect_ratio' => 1.4, 'width' => 10], 'elements' => [
            ['id' => 'a', 'icon' => 'drum_kit', 'x' => 0.5, 'y' => 0.5, 'rotation' => 90],
        ]]);

        $html = $this->render($bandSpace, $rider)->sentHtml();

        $this->assertStringContainsString('class="stage" style="width:182mm;height:130mm"', $html);
        $this->assertStringContainsString('left:91mm;top:65mm;width:36.4mm;height:32.76mm;transform:translate(-50%,-50%) rotate(90deg)', $html);
        $this->assertStringContainsString('Scène de 10 × 7,14 m (largeur × profondeur)', $html);
        $this->assertStringContainsString('<span class="scale-bar-line" style="width:36.4mm"></span>', $html);
        $this->assertStringContainsString('<span>2 m</span>', $html);
    }

    /** A plot saved before #1463 has no width, and prints as the 8 m stage the editor reads it as. */
    public function test_a_plot_with_no_stage_width_prints_8_metres_wide(): void
    {
        [, $bandSpace, $rider] = $this->seed();
        $this->seedStagePlot($rider, ['version' => 1, 'stage' => ['aspect_ratio' => 1.4], 'elements' => [
            ['id' => 'a', 'icon' => 'drum_kit', 'x' => 0.5, 'y' => 0.5, 'scale' => 3.0],
        ]]);

        $html = $this->render($bandSpace, $rider)->sentHtml();

        $this->assertStringContainsString('Scène de 8 × 5,71 m (largeur × profondeur)', $html);
        // 22.75 mm a metre: the kit keeps its own size whatever its old scale said.
        $this->assertStringContainsString('width:45.5mm;height:40.95mm', $html);
    }

    /** The riser takes the size the plot gives it, or, saved with only a scale, the square it was drawn as. */
    public function test_a_riser_is_drawn_at_its_width_and_depth(): void
    {
        [, $bandSpace, $rider] = $this->seed();
        $this->seedStagePlot($rider, ['version' => 1, 'stage' => ['aspect_ratio' => 1.4, 'width' => 10], 'elements' => [
            ['id' => 'a', 'icon' => 'riser', 'x' => 0.5, 'y' => 0.3, 'width' => 3, 'depth' => 2],
            ['id' => 'b', 'icon' => 'riser', 'x' => 0.5, 'y' => 0.7, 'scale' => 2.0],
        ]]);

        $call = $this->render($bandSpace, $rider)->lastCall();
        $html = $call['documents']['index.html'];

        $this->assertStringContainsString('width:54.6mm;height:36.4mm', $html);
        // 6% of 10 m, twice over: a 1.2 m square.
        $this->assertStringContainsString('width:21.84mm;height:21.84mm', $html);
        // Each one a picture of its own size, its shadow 0.409 m around it whatever that size.
        $this->assertSame(['riser-120x120.png', 'riser-300x200.png'], $this->stagePlotAssets($call['assets']));
        $this->assertStringContainsString('<span class="stage-picture" style="width:69.503mm;height:51.303mm">', $html);
        $this->assertStringContainsString('<span class="stage-picture" style="width:36.743mm;height:36.743mm">', $html);
        $this->assertStringContainsString('<img src="riser-300x200.png" alt="">', $html);
        $this->assertStringContainsString('<img src="riser-120x120.png" alt="">', $html);
        $this->assertSame(2, substr_count($html, 'border:0.109mm solid #23272e'));
    }

    /**
     * A drum rug, a rug and a backdrop print at the size the plot gives them, a drum rug saved before
     * it could be sized at its model's 2 by 1.8 m, and a backdrop as deep as its stands.
     */
    public function test_a_drum_rug_a_rug_and_a_backdrop_are_drawn_at_their_size(): void
    {
        [, $bandSpace, $rider] = $this->seed();
        $this->seedStagePlot($rider, ['version' => 1, 'stage' => ['aspect_ratio' => 1.4, 'width' => 10], 'elements' => [
            ['id' => 'a', 'icon' => 'drum_rug', 'x' => 0.3, 'y' => 0.5],
            ['id' => 'b', 'icon' => 'rug', 'x' => 0.7, 'y' => 0.5, 'width' => 3, 'depth' => 2],
            ['id' => 'c', 'icon' => 'backdrop', 'x' => 0.5, 'y' => 0.1, 'width' => 6],
        ]]);

        $call = $this->render($bandSpace, $rider)->lastCall();
        $html = $call['documents']['index.html'];

        // 18.2 mm a metre, each picture its footprint with its shadow around it, its kept ends inside it.
        $this->assertSame(['backdrop-600x70.png', 'drum_rug-200x180.png', 'rug-300x200.png'], $this->stagePlotAssets($call['assets']));
        $this->assertStringContainsString('width:36.4mm;height:32.76mm', $html);
        $this->assertStringContainsString('<span class="stage-picture" style="width:53.762mm;height:50.136mm">', $html);
        $this->assertStringContainsString('width:54.6mm;height:36.4mm', $html);
        $this->assertStringContainsString('<span class="stage-picture" style="width:70.671mm;height:52.457mm">', $html);
        $this->assertStringContainsString('width:109.2mm;height:12.74mm', $html);
        $this->assertStringContainsString('<span class="stage-picture" style="width:131.26mm;height:34.855mm">', $html);
        $this->assertSame(3, substr_count($html, 'border:0.109mm solid #23272e'));
    }

    /**
     * The Plan rounds an old riser's square to the editor's step and keeps it in a riser's range, so
     * the page does too: a scale of 0.25 on a 2 m stage would otherwise print a 3 cm dot.
     *
     * @return iterable<string, array{float, float, string, string}>
     */
    public static function legacyRiserProvider(): iterable
    {
        // 6% of 8 m is 0.48 m, drawn as 0.5 m; 22.75 mm a metre.
        yield 'rounded to the step' => [8.0, 1.0, 'width:11.375mm;height:11.375mm', 'riser-50x50.png'];
        // 6% of a quarter of 2 m is 3 cm, drawn as the smallest riser; 91 mm a metre.
        yield 'clamped to the smallest riser' => [2.0, 0.25, 'width:45.5mm;height:45.5mm', 'riser-50x50.png'];
    }

    #[DataProvider('legacyRiserProvider')]
    public function test_a_riser_saved_with_only_a_scale_prints_at_the_size_the_plan_draws(
        float $stageWidth,
        float $scale,
        string $expectedSize,
        string $expectedAsset,
    ): void {
        [, $bandSpace, $rider] = $this->seed();
        $this->seedStagePlot($rider, ['version' => 1, 'stage' => ['aspect_ratio' => 1.4, 'width' => $stageWidth], 'elements' => [
            ['id' => 'a', 'icon' => 'riser', 'x' => 0.5, 'y' => 0.5, 'scale' => $scale],
        ]]);

        $call = $this->render($bandSpace, $rider)->lastCall();

        $this->assertStringContainsString($expectedSize, $call['documents']['index.html']);
        $this->assertSame([$expectedAsset], $this->stagePlotAssets($call['assets']));
    }

    /** The editor keeps labels off the bar, so it is exactly the height the editor reserves. */
    public function test_the_audience_bar_is_the_height_the_editor_keeps_labels_off(): void
    {
        [, $bandSpace, $rider] = $this->seed();
        $this->seedStagePlot($rider, ['version' => 1, 'stage' => ['aspect_ratio' => 1.4, 'width' => 10], 'elements' => [
            ['id' => 'a', 'icon' => 'drum_kit', 'x' => 0.5, 'y' => 0.5],
        ]]);

        $html = $this->render($bandSpace, $rider)->sentHtml();

        $this->assertStringContainsString('<p class="stage-front" style="height:5mm;line-height:5mm">Face public</p>', $html);
    }

    /** The ink takes the element's colour, as its label does, or the light Plan's ink without one. */
    public function test_a_coloured_element_is_inked_in_its_colour(): void
    {
        [, $bandSpace, $rider] = $this->seed();
        $this->seedStagePlot($rider, ['version' => 1, 'stage' => ['aspect_ratio' => 1.4, 'width' => 10], 'elements' => [
            ['id' => 'a', 'icon' => 'guitar_amp', 'x' => 0.2, 'y' => 0.5, 'label' => 'Ampli', 'colour' => 'red'],
            ['id' => 'b', 'icon' => 'bass_amp', 'x' => 0.8, 'y' => 0.5, 'label' => 'Basse'],
        ]]);

        $html = $this->render($bandSpace, $rider)->sentHtml();

        $this->assertStringContainsString('<img src="guitar_amp-ink-dc2626.png" alt="">', $html);
        $this->assertStringContainsString('<img src="bass_amp-ink-23272e.png" alt="">', $html);
        $this->assertStringContainsString(';color:#dc2626"', $html);
    }

    /** The editor decides each label's side at this size, so the page only follows it. */
    public function test_a_label_is_printed_on_its_stored_side(): void
    {
        [, $bandSpace, $rider] = $this->seed();
        $this->seedStagePlot($rider, ['version' => 1, 'stage' => ['aspect_ratio' => 1.4, 'width' => 10], 'elements' => [
            ['id' => 'a', 'icon' => 'drum_kit', 'x' => 0.5, 'y' => 0.5, 'label' => 'Batterie', 'label_side' => 'above'],
            ['id' => 'b', 'icon' => 'drum_kit', 'x' => 0.2, 'y' => 0.5, 'label' => 'Pads'],
        ]]);

        $html = $this->render($bandSpace, $rider)->sentHtml();

        // Above the kit's 32.76 mm, less the 0.8 mm gap: 65 - 16.38 - 0.8.
        $this->assertMatchesRegularExpression('/class="stage-label stage-label-above"\s+style="left:91mm;top:47.82mm;/', $html);
        // No side stored: below, the default.
        $this->assertMatchesRegularExpression('/class="stage-label stage-label-below"\s+style="left:36.4mm;top:82.18mm;/', $html);
    }

    /**
     * Each element prints its input channels from the rows that point at it (#1466), a stereo row
     * counting both of its own, on the side its label leaves free. A row pointing at an element that
     * is gone, an output, and a list left out of the document print nothing.
     */
    public function test_an_element_prints_its_input_channels_opposite_its_label(): void
    {
        [, $bandSpace, $rider] = $this->seed();
        $this->seedStagePlot($rider, ['version' => 1, 'stage' => ['aspect_ratio' => 1.4, 'width' => 10], 'elements' => [
            ['id' => 'kit', 'icon' => 'drum_kit', 'x' => 0.5, 'y' => 0.5, 'label' => 'Batterie', 'label_side' => 'above'],
            ['id' => 'pads', 'icon' => 'drum_kit', 'x' => 0.2, 'y' => 0.5, 'label' => 'Pads'],
        ]]);
        $printed = TechRiderItemFactory::new([
            'techRider' => $rider,
            'type' => TechRiderItemType::PatchList,
            'title' => 'Patch list',
            'position' => 1,
        ])->create();
        $rows = [
            ['kit', TechRiderPatchDirection::Input, 1, false],
            ['kit', TechRiderPatchDirection::Input, 2, false],
            ['kit', TechRiderPatchDirection::Input, 3, false],
            ['kit', TechRiderPatchDirection::Input, 4, false],
            ['kit', TechRiderPatchDirection::Input, 5, false],
            ['kit', TechRiderPatchDirection::Input, 6, false],
            ['kit', TechRiderPatchDirection::Input, 7, true],
            ['kit', TechRiderPatchDirection::Input, 12, false],
            ['pads', TechRiderPatchDirection::Input, 20, false],
            ['gone', TechRiderPatchDirection::Input, 30, false],
            ['kit', TechRiderPatchDirection::Output, 3, false],
        ];
        foreach ($rows as $position => [$elementId, $direction, $channel, $stereo]) {
            TechRiderPatchRowFactory::new([
                'item' => $printed,
                'direction' => $direction,
                'channel' => $channel,
                'stereo' => $stereo,
                'elementId' => $elementId,
                'position' => $position,
            ])->create();
        }
        $leftOut = TechRiderItemFactory::new([
            'techRider' => $rider,
            'type' => TechRiderItemType::PatchList,
            'title' => 'Acoustique',
            'position' => 2,
            'isIncluded' => false,
        ])->create();
        TechRiderPatchRowFactory::new(['item' => $leftOut, 'channel' => 40, 'elementId' => 'pads'])->create();

        $html = $this->render($bandSpace, $rider)->sentHtml();

        preg_match_all('#<span\s+class="stage-channels stage-label-(\w+)"\s+style="left:([\d.]+)mm;top:([\d.]+)mm;[^"]*"\s*>([^<]*)</span>#', $html, $matches, PREG_SET_ORDER);
        $this->assertSame(
            [
                // The kit's label is above, so its channels go below: 65 + 16.38 + 0.8.
                ['below', '91', '82.18', '1-8, 12'],
                // No side stored is a label below, so the channels go above.
                ['above', '36.4', '47.82', '20'],
            ],
            array_map(static fn (array $match): array => array_slice($match, 1), $matches),
        );
    }

    /**
     * Each patch list numbers its own channels, so an element patched in two prints a group for each,
     * in the order the lists print, rather than one merged run (#1486). A list left out adds none.
     */
    public function test_an_element_in_two_patch_lists_prints_a_channel_group_for_each(): void
    {
        [, $bandSpace, $rider] = $this->seed();
        $this->seedStagePlot($rider, ['version' => 1, 'stage' => ['aspect_ratio' => 1.4, 'width' => 10], 'elements' => [
            ['id' => 'kit', 'icon' => 'drum_kit', 'x' => 0.5, 'y' => 0.5, 'label' => 'Batterie', 'label_side' => 'above'],
        ]]);
        // Created before the electric list but printed after it: the order is the outline's.
        $lists = [
            ['Acoustique', 2, true, 6],
            ['Électrique', 1, true, 8],
            ['Secours', 3, false, 4],
        ];
        foreach ($lists as [$title, $position, $isIncluded, $channels]) {
            $list = TechRiderItemFactory::new([
                'techRider' => $rider,
                'type' => TechRiderItemType::PatchList,
                'title' => $title,
                'position' => $position,
                'isIncluded' => $isIncluded,
            ])->create();
            foreach (range(1, $channels) as $channel) {
                TechRiderPatchRowFactory::new([
                    'item' => $list,
                    'direction' => TechRiderPatchDirection::Input,
                    'channel' => $channel,
                    'elementId' => 'kit',
                    'position' => $channel - 1,
                ])->create();
            }
        }

        $html = $this->render($bandSpace, $rider)->sentHtml();

        preg_match_all('#<span\s+class="stage-channels[^"]*"[^>]*>([^<]*)</span>#', $html, $matches);
        $this->assertSame(['1-8 / 1-6'], $matches[1]);
    }

    /** Reachable before a file is picked, and again after the referenced file is deleted (SET NULL). */
    /** A document with no file has nothing to print, so it is left out like any empty item (#1090). */
    public function test_a_document_item_with_no_file_is_left_out(): void
    {
        [, $bandSpace, $rider] = $this->seed();
        TechRiderItemFactory::new([
            'techRider' => $rider,
            'type' => TechRiderItemType::Document,
            'title' => 'Plan de salle',
            'position' => 0,
        ])->create();

        $gotenberg = $this->render($bandSpace, $rider);

        $this->assertCount(1, $gotenberg->calls());
        $this->assertStringNotContainsString('Plan de salle', $gotenberg->lastCall()['documents']['index.html']);
    }

    /** Page 1 opens on a compact header rather than a cover that filled a page with two lines (#1090). */
    public function test_page_one_opens_on_a_compact_header_rather_than_a_cover(): void
    {
        [, $bandSpace, $rider] = $this->seed('Rider été 2026');
        $this->addTextItem($rider, 'Catering', 0);

        $html = $this->render($bandSpace, $rider)->lastCall()['documents']['index.html'];

        $this->assertMatchesRegularExpression(
            '#<header class="rider-header">.*' . preg_quote($bandSpace->name, '#') . '.*Rider été 2026.*Édité le \d{2}/\d{2}/\d{4}.*</header>\s*<section class="item">#s',
            $html,
        );
        $this->assertStringNotContainsString('class="cover"', $html);
    }

    /** Every page names the band and the rider in its footer, and a rider in one render numbers its pages. */
    public function test_every_page_carries_a_footer_naming_the_rider_and_numbering_the_page(): void
    {
        [, $bandSpace, $rider] = $this->seed('Rider été 2026');
        $this->addTextItem($rider, 'Catering', 0);

        $documents = $this->render($bandSpace, $rider)->lastCall()['documents'];

        $this->assertMatchesRegularExpression(
            '#' . preg_quote($bandSpace->name, '#') . ' · Rider été 2026 · édité le \d{2}/\d{2}/\d{4}#',
            $documents['footer.html'],
        );
        $this->assertStringContainsString('<span class="pageNumber"></span> / <span class="totalPages"></span>', $documents['footer.html']);
        // Page 1 already opens on the band and the rider, and a header cannot be left off it.
        $this->assertArrayNotHasKey('header.html', $documents);
    }

    /** The day is the one in UTC, so an export made just after midnight in Paris carries the day before. */
    #[DataProvider('exportTimeProvider')]
    public function test_the_header_and_the_footer_carry_the_day_of_the_export(string $now, string $expectedDay): void
    {
        self::mockTime($now);
        [, $bandSpace, $rider] = $this->seed('Rider été 2026');
        $this->addTextItem($rider, 'Catering', 0);

        $documents = $this->render($bandSpace, $rider)->lastCall()['documents'];

        $this->assertStringContainsString('<div class="rider-header-date">Édité le ' . $expectedDay . '</div>', $documents['index.html']);
        $this->assertStringContainsString(' · Rider été 2026 · édité le ' . $expectedDay . ' · page ', $documents['footer.html']);
    }

    /** @return iterable<string, array{string, string}> */
    public static function exportTimeProvider(): iterable
    {
        yield 'half past midnight in Paris, still the day before in UTC' => ['2026-06-14 22:30:00', '14/06/2026'];
        yield 'the last second of the day' => ['2026-06-14 23:59:59', '14/06/2026'];
        yield 'midnight' => ['2026-06-15 00:00:00', '15/06/2026'];
        yield 'the first second of the day' => ['2026-06-15 00:00:01', '15/06/2026'];
    }

    /** A heading over « nothing here » told the venue less than no heading, so empty sections are left out (#1090). */
    public function test_empty_sections_are_left_out(): void
    {
        [, $bandSpace, $rider] = $this->seed();
        $this->addTextItem($rider, 'Catering', 0);
        TechRiderItemFactory::new(['techRider' => $rider, 'type' => TechRiderItemType::Text, 'title' => 'Éclairage', 'position' => 1, 'content' => [
            'type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => '   ']]]],
        ]])->create();
        TechRiderItemFactory::new(['techRider' => $rider, 'type' => TechRiderItemType::StagePlot, 'title' => 'Plan de scène', 'position' => 2, 'content' => [
            'version' => 1, 'elements' => [],
        ]])->create();
        TechRiderItemFactory::new(['techRider' => $rider, 'type' => TechRiderItemType::PatchList, 'title' => 'Patch list', 'position' => 3])->create();

        $html = $this->render($bandSpace, $rider)->lastCall()['documents']['index.html'];

        $this->assertStringContainsString('Catering', $html);
        $this->assertStringNotContainsString('Éclairage', $html);
        $this->assertStringNotContainsString('Plan de scène', $html);
        $this->assertStringNotContainsString('Patch list', $html);
    }

    /**
     * Page 1 must say whose document it is. A rider opening on an attached PDF would otherwise open
     * on a page carrying neither the band nor the rider, so it keeps the header on a page of its own
     * in front: the one case where that page remains.
     */
    public function test_a_rider_opening_on_an_attachment_opens_on_its_header(): void
    {
        [$user, $bandSpace, $rider] = $this->seed();
        $this->addPdfAttachment($user, $bandSpace, $rider, position: 0);
        $this->addTextItem($rider, 'Catering', 1);

        $calls = $this->render($bandSpace, $rider)->calls();

        $this->assertCount(3, $calls, 'The header page, the content after the attachment, then the merge');
        $this->assertStringContainsString('class="rider-header"', $calls[0]['documents']['index.html']);
        $this->assertStringNotContainsString('class="item"', $calls[0]['documents']['index.html']);
        $this->assertStringContainsString('Catering', $calls[1]['documents']['index.html']);
        $this->assertStringNotContainsString('class="rider-header"', $calls[1]['documents']['index.html']);
        // The header page is 00, so it comes first in the merge, ahead of the attachment.
        $this->assertSame(['00.pdf', '01.pdf', '02.pdf'], array_keys($calls[2]['assets']));
    }

    public function test_a_rider_made_only_of_an_attachment_still_opens_on_its_header(): void
    {
        [$user, $bandSpace, $rider] = $this->seed();
        $this->addPdfAttachment($user, $bandSpace, $rider, position: 0);

        $calls = $this->render($bandSpace, $rider)->calls();

        $this->assertCount(2, $calls, 'The header page, then the merge');
        $this->assertStringContainsString('class="rider-header"', $calls[0]['documents']['index.html']);
        $this->assertSame(['00.pdf', '01.pdf'], array_keys($calls[1]['assets']));
    }

    /** A rider with nothing to print is still a document: its header, on one page. */
    public function test_a_rider_with_nothing_to_print_still_renders_its_header(): void
    {
        [, $bandSpace, $rider] = $this->seed();
        TechRiderItemFactory::new(['techRider' => $rider, 'type' => TechRiderItemType::PatchList, 'title' => 'Patch list', 'position' => 0])->create();

        $gotenberg = $this->render($bandSpace, $rider);

        $this->assertCount(1, $gotenberg->calls());
        $html = $gotenberg->lastCall()['documents']['index.html'];
        $this->assertStringContainsString('class="rider-header"', $html);
        $this->assertStringNotContainsString('class="item"', $html);
    }

    /** The flag is honoured nowhere else on the server, so the export is the only thing enforcing it. */
    public function test_an_excluded_item_is_left_out(): void
    {
        [, $bandSpace, $rider] = $this->seed();
        $this->addTextItem($rider, 'Visible', 0);
        $this->addTextItem($rider, 'Cachée', 1, included: false);

        $gotenberg = $this->render($bandSpace, $rider);
        $html = $gotenberg->lastCall()['documents']['index.html'];

        $this->assertStringContainsString('Visible', $html);
        $this->assertStringNotContainsString('Cachée', $html);
    }

    /** The fetch join carries no ORDER BY, so the renderer sorting is the only thing ordering these. */
    public function test_items_are_composed_in_position_order(): void
    {
        [, $bandSpace, $rider] = $this->seed();
        $this->addTextItem($rider, 'Troisième', 2);
        $this->addTextItem($rider, 'Premier', 0);
        $this->addTextItem($rider, 'Deuxième', 1);

        $gotenberg = $this->render($bandSpace, $rider);
        $html = $gotenberg->lastCall()['documents']['index.html'];

        $this->assertLessThan(strpos($html, 'Deuxième'), strpos($html, 'Premier'));
        $this->assertLessThan(strpos($html, 'Troisième'), strpos($html, 'Deuxième'));
    }

    /**
     * The venue reads an English rider in English (#1498): every word the document prints, the date, the
     * column heads, who brings each line, the colours and the catalogue's names. What the band wrote stays
     * as written. The translator is left on French, so the rider is what decides.
     */
    public function test_an_english_rider_prints_in_english(): void
    {
        [, $bandSpace, $rider] = $this->seed('UK tour', language: TechRiderLanguage::English);
        $patchList = $this->addPatchList($rider);
        TechRiderPatchRowFactory::new([
            'item' => $patchList, 'direction' => TechRiderPatchDirection::Input, 'channel' => 1, 'position' => 0,
            'name' => 'KICK IN', 'stand' => 'Short boom stand', 'phantomPower' => true, 'routing' => 'Split A1', 'colour' => TechRiderColour::Red,
        ])->create();
        TechRiderPatchRowFactory::new([
            'item' => $patchList, 'direction' => TechRiderPatchDirection::Output, 'channel' => 1, 'position' => 0,
            'name' => 'MON 1', 'monitorType' => 'Wedge 15"',
        ])->create();
        $backline = TechRiderItemFactory::new([
            'techRider' => $rider, 'type' => TechRiderItemType::Backline, 'title' => 'Backline', 'position' => 1,
        ])->create();
        TechRiderBacklineRowFactory::new(['item' => $backline, 'name' => 'Bass amp', 'providedBy' => TechRiderBacklineProvider::Band, 'position' => 0])->create();
        TechRiderBacklineRowFactory::new(['item' => $backline, 'name' => 'Drum rug', 'position' => 1])->create();
        TechRiderItemFactory::new(['techRider' => $rider, 'type' => TechRiderItemType::StagePlot, 'title' => 'Stage plot', 'position' => 2, 'content' => [
            'version' => 1,
            'stage' => ['aspect_ratio' => 1.4, 'width' => 10],
            'elements' => [['id' => 'kit', 'icon' => 'drum_kit', 'x' => 0.5, 'y' => 0.5, 'label' => 'Batterie']],
            'legend' => [['icon' => 'kick_drum', 'label' => ''], ['icon' => 'drum_kit', 'label' => 'Batterie']],
        ]])->create();

        $documents = $this->render($bandSpace, $rider)->lastCall()['documents'];
        $html = $documents['index.html'];

        $this->assertStringStartsWith("<!DOCTYPE html>\n<html lang=\"en\">", $html);
        $this->assertMatchesRegularExpression('#<div class="rider-header-date">Issued on \d{1,2} [A-Z][a-z]+ \d{4}</div>#', $html);
        $this->assertStringContainsString('<p class="patch-caption">Inputs</p>', $html);
        $this->assertStringContainsString('<p class="patch-caption">Monitors</p>', $html);
        $this->assertMatchesRegularExpression(
            '#<th class="num">Channel</th>\s*<th>Name</th>\s*<th>Mic</th>\s*<th>Stand</th>\s*<th class="flag">48V</th>\s*<th>Routing</th>\s*<th>Colour</th>#',
            $html,
        );
        $this->assertMatchesRegularExpression(
            '#<td class="num">1</td>\s*<td>KICK IN</td>\s*<td class="to-specify">to be confirmed</td>\s*<td>Short boom stand</td>\s*<td class="flag">48V</td>\s*<td>Split A1</td>\s*<td>\s*<span class="chip" style="background:\#dc2626"></span>Red\s*</td>#',
            $html,
        );
        $this->assertMatchesRegularExpression('#<th class="num">Channel</th>\s*<th>Name</th>\s*<th>Mic</th>\s*<th>Type</th>\s*<th>Routing</th>\s*<th>Colour</th>#', $html);
        $this->assertMatchesRegularExpression('#<th class="num">Qty</th>\s*<th>Item</th>\s*<th>Provided by</th>\s*<th>Note</th>#', $html);
        $this->assertMatchesRegularExpression(
            '#<td class="num">1</td>\s*<td>Bass amp</td>\s*<td>The band</td>.*<td class="num">1</td>\s*<td>Drum rug</td>\s*<td>The promoter</td>#s',
            $html,
        );
        $this->assertStringContainsString('<span>Stage 10 × 7.14 m (width × depth)</span>', $html);
        $this->assertStringContainsString('>Audience</p>', $html);
        // The catalogue's name where the band left the legend blank, the band's own word where it wrote one.
        $this->assertMatchesRegularExpression('#<span>Kick drum</span>.*<span>Batterie</span>#s', $html);
        $this->assertMatchesRegularExpression('#^<!DOCTYPE html>\n<html lang="en">#', $documents['footer.html']);
        $this->assertMatchesRegularExpression('# · UK tour · issued on \d{1,2} [A-Z][a-z]+ \d{4} · page <span class="pageNumber"></span>#', $documents['footer.html']);
        foreach (['Édité', 'Entrées', 'Retours', 'Canal', 'Fourni par', 'Le groupe', 'organisateur', 'Rouge', 'à préciser', 'Scène de', 'Face public', 'Grosse caisse'] as $french) {
            $this->assertStringNotContainsString($french, $html . $documents['footer.html']);
        }
    }

    /** The rider decides, not the member: a French rider exported from the English site prints in French. */
    public function test_a_french_rider_prints_in_french_whatever_the_language_of_the_member(): void
    {
        [, $bandSpace, $rider] = $this->seed('Rider été 2026');
        $item = $this->addPatchList($rider);
        TechRiderPatchRowFactory::new([
            'item' => $item, 'direction' => TechRiderPatchDirection::Input, 'channel' => 1, 'position' => 0, 'colour' => TechRiderColour::Red,
        ])->create();
        $this->seedStagePlot($rider, ['version' => 1, 'stage' => ['aspect_ratio' => 1.4, 'width' => 10], 'elements' => [
            ['id' => 'kit', 'icon' => 'drum_kit', 'x' => 0.5, 'y' => 0.5],
        ], 'legend' => [['icon' => 'kick_drum', 'label' => '']]]);
        $localeSwitcher = self::getContainer()->get(LocaleSwitcher::class);
        $localeSwitcher->setLocale('en');

        $documents = $this->render($bandSpace, $rider)->lastCall()['documents'];
        $html = $documents['index.html'];

        $this->assertStringStartsWith("<!DOCTYPE html>\n<html lang=\"fr\">", $html);
        $this->assertMatchesRegularExpression('#<div class="rider-header-date">Édité le \d{2}/\d{2}/\d{4}</div>#', $html);
        $this->assertMatchesRegularExpression(
            '#<th class="num">Canal</th>\s*<th>Nom</th>\s*<th>Micro</th>\s*<th>Routage</th>\s*<th>Couleur</th>#',
            $html,
        );
        $this->assertMatchesRegularExpression('#<td class="to-specify">à préciser</td>.*</span>Rouge\s*</td>#s', $html);
        $this->assertStringContainsString('<span>Scène de 10 × 7,14 m (largeur × profondeur)</span>', $html);
        $this->assertStringContainsString('<span>Grosse caisse</span>', $html);
        $this->assertMatchesRegularExpression('# · Rider été 2026 · édité le \d{2}/\d{2}/\d{4} · page #', $documents['footer.html']);
        // The member's own language is back once the document is printed.
        $this->assertSame('en', $localeSwitcher->getLocale());
    }

    // ------------------------------------------------------------------ helpers

    /**
     * @return array{\App\Entity\User, BandSpace, TechRider}
     */
    private function seed(
        string $name = 'Fiche technique',
        bool $archived = false,
        TechRiderLanguage $language = TechRiderLanguage::French,
    ): array {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();
        $rider = TechRiderFactory::new([
            'bandSpace' => $bandSpace,
            'name' => $name,
            'language' => $language,
            'archiveDatetime' => $archived ? new \DateTimeImmutable('-1 day') : null,
        ])->create();

        return [$user, $bandSpace, $rider];
    }

    private function addTextItem(object $rider, string $title, int $position, bool $included = true): void
    {
        TechRiderItemFactory::new([
            'techRider' => $rider,
            'type' => TechRiderItemType::Text,
            'title' => $title,
            'position' => $position,
            'isIncluded' => $included,
            // Some text, or the item is empty and left out of the document (#1090).
            'content' => ['type' => 'doc', 'content' => [
                ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Contenu de la section ' . $title]]],
            ]],
        ])->create();
    }

    private function addPatchList(object $rider): object
    {
        return TechRiderItemFactory::new([
            'techRider' => $rider,
            'type' => TechRiderItemType::PatchList,
            'title' => 'Patch list',
            'position' => 0,
        ])->create();
    }

    /**
     * The inputs table and the outputs table, split on the outputs caption.
     *
     * @return array{string, string}
     */
    private function patchTables(string $html): array
    {
        $outputsStart = strpos($html, '<p class="patch-caption">Retours</p>');
        self::assertIsInt($outputsStart);

        return [substr($html, 0, $outputsStart), substr($html, $outputsStart)];
    }

    private function addPdfAttachment(
        object $user,
        object $bandSpace,
        object $rider,
        int $position,
        ?string $degrade = null,
    ): void {
        $bytes = match ($degrade) {
            'not-a-pdf' => 'GIF89a this is not a pdf at all',
            'encrypted' => "%PDF-1.7\n1 0 obj\n<<>>\nendobj\ntrailer\n<< /Encrypt 9 0 R >>\n%%EOF\n",
            default => "%PDF-1.4\n1 0 obj\n<</Type /Page>>\nendobj\ntrailer\n<<>>\n%%EOF\n",
        };

        $storagePath = 'rider-' . bin2hex(random_bytes(4)) . '.pdf';
        $file = BandSpaceFileFactory::new([
            'bandSpace' => $bandSpace,
            'createdBy' => $user,
            'originalName' => 'Plan de salle.pdf',
            'archiveDatetime' => $degrade === 'archived' ? new \DateTimeImmutable('-1 day') : null,
        ])->create();

        if ($degrade !== 'no-version') {
            $version = BandSpaceFileVersionFactory::new([
                'bandSpaceFile' => $file,
                'versionNumber' => 1,
                'createdBy' => $user,
                'mimeType' => $degrade === 'bad-mime' ? 'audio/mpeg' : 'application/pdf',
                'size' => $degrade === 'huge' ? 400 * 1024 * 1024 : strlen($bytes),
                'storagePath' => $storagePath,
            ])->create();
            $file->currentVersion = $version;
        }

        self::getContainer()->get(EntityManagerInterface::class)->flush();

        if ($degrade !== 'missing-bytes' && $degrade !== 'no-version') {
            self::getContainer()->get('oneup_flysystem.musicall_filesystem')
                ->write('/band_space_files/' . $bandSpace->id . '/' . $storagePath, $bytes);
        }

        TechRiderItemFactory::new([
            'techRider' => $rider,
            'type' => TechRiderItemType::Document,
            'title' => 'Plan de salle',
            'position' => $position,
            'file' => $file,
        ])->create();
    }

    /**
     * @param array<string, mixed> $plot
     */
    private function seedStagePlot(object $rider, array $plot): void
    {
        TechRiderItemFactory::new([
            'techRider' => $rider,
            'type' => TechRiderItemType::StagePlot,
            'title' => 'Plan de scène',
            'position' => 0,
            'content' => $plot,
        ])->create();
    }

    /**
     * The pictures among the uploaded assets, sorted, the fonts left out.
     *
     * @param array<string, string> $assets
     *
     * @return list<string>
     */
    private function stagePlotAssets(array $assets): array
    {
        $pictures = array_values(array_filter(
            array_keys($assets),
            static fn (string $name): bool => !str_ends_with($name, '.ttf'),
        ));
        sort($pictures);

        return $pictures;
    }

    /** Renders through the service so a rider can be exercised without loginUser's one-request life. */
    private function render(object $bandSpace, object $rider): RecordingGotenbergClient
    {
        $gotenberg = self::getContainer()->get(RecordingGotenbergClient::class);
        $entity = self::getContainer()->get(TechRiderRepository::class)
            ->findOneByIdAndBandSpace((string) $rider->id, $bandSpace);

        self::assertInstanceOf(TechRider::class, $entity);
        self::getContainer()->get(TechRiderPdfRenderer::class)->render($entity);

        return $gotenberg;
    }

    private function url(object $bandSpace, object $rider): string
    {
        return sprintf('/api/band_spaces/%s/tech_riders/%s/pdf', $bandSpace->id, $rider->id);
    }
}
