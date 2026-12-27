<?php declare(strict_types=1);

namespace App\Service\BandSpace\TechRider;

use App\Entity\BandSpace\TechRider;
use App\Entity\BandSpace\TechRiderBacklineRow;
use App\Entity\BandSpace\TechRiderItem;
use App\Entity\BandSpace\TechRiderPatchRow;
use App\Enum\BandSpace\TechRiderBacklineColumn;
use App\Enum\BandSpace\TechRiderItemType;
use App\Enum\BandSpace\TechRiderPatchColumn;
use App\Enum\BandSpace\TechRiderPatchDirection;
use Psr\Clock\ClockInterface;
use Sensiolabs\GotenbergBundle\Builder\BuilderFileInterface;
use Sensiolabs\GotenbergBundle\Builder\Pdf\HtmlPdfBuilder;
use Sensiolabs\GotenbergBundle\Builder\Pdf\MergePdfBuilder;
use Sensiolabs\GotenbergBundle\Enumeration\PaperSize;
use Sensiolabs\GotenbergBundle\Enumeration\Unit;
use Sensiolabs\GotenbergBundle\Exception\ExceptionInterface as GotenbergException;
use Sensiolabs\GotenbergBundle\GotenbergPdfInterface;
use Sensiolabs\GotenbergBundle\Processor\InMemoryProcessor;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpClientException;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

use function Symfony\Component\String\u;

/**
 * Renders a whole tech rider to PDF. Callers depend only on render() returning the bytes.
 *
 * A rider is not one document but a sequence, because a document item points at a real PDF that
 * cannot share a page with rider content. So the rider is walked into **segments**: contiguous runs
 * of ordinary items become one HTML render each, and every mergeable attachment becomes a segment of
 * its own. A rider with no PDF attachment is a single segment and costs exactly one request, the same
 * as the setlist export.
 *
 * Bytes rather than a stream, for the reason SetlistPdfRenderer records: GotenbergFileResult::stream()
 * builds its own Content-Disposition with no ASCII fallback, which is the #731 crash.
 *
 * The whole render runs in the rider's language (#1498), whatever the member exporting it reads the
 * site in: every word the document prints goes through the translator, the catalogue's names and the
 * members' instruments included.
 */
readonly class TechRiderPdfRenderer
{
    private const string FONT_DIRECTORY = 'assets/fonts/pdf';
    private const string FONT_FAMILY = 'Rider Inter';
    private const string FONT_REGULAR_FILE = 'Inter-Regular.ttf';
    private const string FONT_BOLD_FILE = 'Inter-Bold.ttf';

    private const float MARGIN_TOP_MM = 16.0;
    private const float MARGIN_BOTTOM_MM = 14.0;
    private const float MARGIN_SIDE_MM = 14.0;

    /** Characters per name in the footer, which holds band, rider, date and page on one line. */
    private const int FOOTER_NAME_WIDTH = 50;

    /**
     * An attachment above this is named rather than included.
     *
     * A band space file may be up to 500 MiB, which must never reach this process: even streamed to
     * disk it would be uploaded to Gotenberg and merged. A rider attachment is a stage plan or a
     * photo, so this is generous, and the size is known from the version row without reading a byte.
     */
    private const int MAX_ATTACHMENT_BYTES = 20 * 1024 * 1024;

    public function __construct(
        private Environment $twig,
        private GotenbergPdfInterface $gotenberg,
        private TipTapHtmlRenderer $tipTapRenderer,
        private TechRiderContactsRenderer $contactsRenderer,
        private TechRiderAttachmentReader $attachmentReader,
        private TechRiderItemEmptiness $emptiness,
        private TechRiderStagePlotPrintLayout $stagePlotLayout,
        private LocaleSwitcher $localeSwitcher,
        private TranslatorInterface $translator,
        #[Autowire('%kernel.project_dir%')]
        private string $projectDir,
        private ClockInterface $clock,
    ) {
    }

    public function render(TechRider $rider): string
    {
        return $this->localeSwitcher->runWithLocale($rider->language->value, fn (): string => $this->renderInLanguage($rider));
    }

    private function renderInLanguage(TechRider $rider): string
    {
        $filesystem = new Filesystem();
        $workspace = sprintf('%s/tech-rider-%s', sys_get_temp_dir(), bin2hex(random_bytes(8)));
        $filesystem->mkdir($workspace);

        try {
            return $this->renderSegments($rider, $workspace);
        } finally {
            // Whatever happened, the spooled attachments go. They can be hundreds of megabytes.
            $filesystem->remove($workspace);
        }
    }

    /**
     * Walks the rider into segments, then renders and if necessary merges them.
     */
    private function renderSegments(TechRider $rider, string $workspace): string
    {
        /** @var list<array{html: string, assets: list<string>}|array{pdf: string}> $segments */
        $segments = [];

        /** @var list<array<string, mixed>> $pending */
        $pending = [];
        /** @var list<string> $pendingAssets */
        $pendingAssets = [];
        $isFirstHtmlSegment = true;
        $generatedAt = $this->clock->now()->format($rider->language->dateFormat());

        // The first run of rider content opens with the compact header (#1090), so an ordinary rider
        // has no cover page. A run with nothing in it renders nothing, with one exception: page 1 must
        // say whose document it is. A rider opening on an attached PDF, or holding nothing to print,
        // gets the header on a page of its own in front, the only case where that page remains.
        $flush = function (bool $headerFirst = false) use ($rider, $generatedAt, &$segments, &$pending, &$pendingAssets, &$isFirstHtmlSegment): void {
            if ($pending === [] && !($headerFirst && $segments === [])) {
                return;
            }

            $segments[] = [
                'html' => $this->renderHtml($rider, $pending, $isFirstHtmlSegment, $generatedAt),
                'assets' => array_values(array_unique($pendingAssets)),
            ];
            $isFirstHtmlSegment = false;
            $pending = [];
            $pendingAssets = [];
        };

        $items = $this->printedItems($rider);
        $channelsByElement = $this->inputChannelsByElement($items);

        foreach ($items as $item) {
            if ($item->type === TechRiderItemType::Document) {
                $attachment = $this->attachmentReader->prepare($item, $workspace, self::MAX_ATTACHMENT_BYTES);

                if ($attachment['kind'] === 'merge') {
                    $flush(headerFirst: true);
                    $segments[] = ['pdf' => $attachment['path']];

                    continue;
                }

                if ($attachment['kind'] === 'image') {
                    $pendingAssets[] = $attachment['path'];
                }

                $pending[] = $this->documentViewModel($item, $attachment);

                continue;
            }

            $pending[] = $this->viewModel($item, $workspace, $pendingAssets, $channelsByElement);
        }

        $flush(headerFirst: true);

        return $this->produce($rider, $segments, $workspace, $generatedAt);
    }

    /**
     * @param list<array{html: string, assets: list<string>}|array{pdf: string}> $segments
     */
    private function produce(TechRider $rider, array $segments, string $workspace, string $generatedAt): string
    {
        // The ordinary rider: one render, no temp file, no merge, and the only case where Gotenberg's
        // page numbers are the document's.
        if (count($segments) === 1 && isset($segments[0]['html'])) {
            return $this->generate($this->htmlBuilder($rider, $segments[0]['html'], $segments[0]['assets'], $generatedAt, numbered: true));
        }

        $filesystem = new Filesystem();
        $paths = [];
        // Gotenberg merges in **alphabetical order of filename**, not in the order the files are
        // sent, so the ordinal is what preserves the composed order of the rider. Named any other
        // way, an attachment called "Plan de salle.pdf" sorts before the page that opens the rider.
        //
        // The width is derived rather than fixed, because alphabetical is not numeric: with two
        // digits, "100.pdf" sorts ahead of "20.pdf" and a rider with enough attachments comes out
        // shuffled. Nothing caps how many items a rider may hold.
        $width = max(2, strlen((string) (count($segments) - 1)));

        foreach ($segments as $index => $segment) {
            $path = sprintf('%s/%0' . $width . 'd.pdf', $workspace, $index);

            if (isset($segment['pdf'])) {
                $filesystem->rename($segment['pdf'], $path);
                $paths[] = $path;

                continue;
            }

            // Merging takes paths, never bytes, and insists on a .pdf extension.
            $filesystem->dumpFile($path, $this->generate($this->htmlBuilder($rider, $segment['html'], $segment['assets'], $generatedAt, numbered: false)));
            $paths[] = $path;
        }

        return $this->generate($this->gotenberg->merge()->files(...$paths)->processor(new InMemoryProcessor()));
    }

    /**
     * Returns the marker interface rather than HtmlPdfBuilder because in dev every builder is wrapped
     * in a TraceableBuilder that proxies through __call, so a concrete return type errors on the first
     * call. The docblock is what keeps the chain statically checked.
     *
     * @param list<string> $assets
     * @param bool          $numbered whether the footer prints page numbers: Gotenberg numbers each
     *                                render on its own, so they are only right for a single render
     *
     * @return HtmlPdfBuilder
     */
    private function htmlBuilder(TechRider $rider, string $html, array $assets, string $generatedAt, bool $numbered): BuilderFileInterface
    {
        $fontDirectory = $this->projectDir . '/' . self::FONT_DIRECTORY;

        return $this->gotenberg->html()
            ->contentRaw($html)
            ->assets(
                $fontDirectory . '/' . self::FONT_REGULAR_FILE,
                $fontDirectory . '/' . self::FONT_BOLD_FILE,
                ...$assets,
            )
            ->paperStandardSize(PaperSize::A4)
            ->margins(
                self::MARGIN_TOP_MM,
                self::MARGIN_BOTTOM_MM,
                self::MARGIN_SIDE_MM,
                self::MARGIN_SIDE_MM,
                Unit::Millimeters,
            )
            // Shortened, so a long name cannot wrap onto a second line the bottom margin would clip.
            ->footer('pdf/tech_rider/_page_footer.html.twig', [
                'lang' => $rider->language->value,
                'band_name' => mb_strimwidth($rider->bandSpace->name, 0, self::FOOTER_NAME_WIDTH, '…'),
                'rider_name' => mb_strimwidth($rider->name, 0, self::FOOTER_NAME_WIDTH, '…'),
                'issued_on' => $this->translator->trans('band_space.tech_rider.pdf.footer_issued_on', ['date' => $generatedAt]),
                'page' => $this->translator->trans('band_space.tech_rider.pdf.page'),
                'numbered' => $numbered,
            ])
            ->printBackground()
            ->processor(new InMemoryProcessor());
    }

    /**
     * A failed render is a dependency failure, not a client mistake, so it is a 502 rather than the
     * 500 an uncaught transport error would produce.
     */
    private function generate(BuilderFileInterface $builder): string
    {
        try {
            /**
             * InMemoryProcessor is ProcessorInterface<string>, but the builders are not generic over
             * their processor, so PHPStan resolves process() to the default NullProcessor's null.
             *
             * @var string $pdf
             */
            $pdf = $builder->generate()->process();
        } catch (GotenbergException|HttpClientException $e) {
            throw new HttpException(
                Response::HTTP_BAD_GATEWAY,
                'common.pdf_service_unavailable',
                $e,
            );
        }

        return $pdf;
    }

    /**
     * The items that belong in the document, in the order they were composed.
     *
     * isIncluded is filtered nowhere else on the server, so this is where it is honoured. An empty
     * item is left out too (#1090): a heading over « nothing here » told the venue less than no
     * heading at all. And the sort is not optional: the repository's fetch join carries no ORDER BY,
     * and an entity OrderBy does not apply to a fetch-joined collection.
     *
     * @return list<TechRiderItem>
     */
    private function printedItems(TechRider $rider): array
    {
        $items = array_values(array_filter(
            $rider->items->toArray(),
            fn (TechRiderItem $item): bool => $item->isIncluded && !$this->emptiness->isEmpty($item),
        ));

        usort($items, static fn (TechRiderItem $a, TechRiderItem $b): int => $a->position <=> $b->position);

        return $items;
    }

    /**
     * @param list<string>                   $assets            collects the stage plot pictures this item needs
     * @param array<string, list<list<int>>> $channelsByElement from inputChannelsByElement()
     *
     * @return array<string, mixed>
     */
    private function viewModel(TechRiderItem $item, string $workspace, array &$assets, array $channelsByElement): array
    {
        $base = ['type' => $item->type->value, 'title' => $item->title, 'anchor' => self::anchor($item)];

        return match ($item->type) {
            TechRiderItemType::Text => $base + ['html' => $this->tipTapRenderer->render($item->content)],
            TechRiderItemType::PatchList => $base + $this->patchListViewModel($item),
            TechRiderItemType::Backline => $base + $this->backlineViewModel($item),
            TechRiderItemType::StagePlot => $base + $this->stagePlotViewModel($item, $workspace, $assets, $channelsByElement),
            TechRiderItemType::Contacts => $base + $this->contactsViewModel($item),
            TechRiderItemType::Document => $base,
        };
    }

    /**
     * The named destination the editor's preview jumps to. Chromium only writes a destination for an
     * anchor that a link points at, hence the title linking to itself in the template.
     */
    private static function anchor(TechRiderItem $item): string
    {
        return 'item-' . $item->id;
    }

    /**
     * @param array{kind: string, path?: string, name: string, reason?: string} $attachment
     *
     * @return array<string, mixed>
     */
    private function documentViewModel(TechRiderItem $item, array $attachment): array
    {
        $base = [
            'type' => $item->type->value,
            'title' => $item->title,
            'anchor' => self::anchor($item),
            'name' => $attachment['name'],
        ];

        if ($attachment['kind'] === 'image') {
            return $base + ['image' => basename($attachment['path'] ?? '')];
        }

        return $base + ['reason' => $attachment['reason'] ?? ''];
    }

    /**
     * Patch rows sort by direction **then** position: position restarts per direction, so on its own
     * it is not a total order and the two tables would interleave.
     *
     * @return array<string, mixed>
     */
    private function patchListViewModel(TechRiderItem $item): array
    {
        $rows = $item->patchRows->toArray();
        usort($rows, static fn (TechRiderPatchRow $a, TechRiderPatchRow $b): int => $a->position <=> $b->position);

        return [
            'inputs' => $this->patchTable(TechRiderPatchDirection::Input, $rows),
            'outputs' => $this->patchTable(TechRiderPatchDirection::Output, $rows),
        ];
    }

    /**
     * @param list<TechRiderPatchRow> $rows every row of the list, in position order
     *
     * @return array{label: string, columns: list<array{field: string, property: string, label: string, to_specify: bool}>, rows: list<TechRiderPatchRow>}
     */
    private function patchTable(TechRiderPatchDirection $direction, array $rows): array
    {
        $rows = array_values(array_filter($rows, static fn (TechRiderPatchRow $row): bool => $row->direction === $direction));
        $columns = array_values(array_filter(
            TechRiderPatchColumn::cases(),
            static fn (TechRiderPatchColumn $column): bool => self::printsPatchColumn($column, $direction, $rows),
        ));

        return [
            'label' => $direction->trans($this->translator),
            'columns' => array_map(
                fn (TechRiderPatchColumn $column): array => [
                    'field' => $column->value,
                    'property' => u($column->value)->camel()->toString(),
                    'label' => $column->trans($this->translator),
                    // A blank cell here prints « à préciser », as the readiness card counts it (riderCompleteness.js).
                    'to_specify' => $direction === TechRiderPatchDirection::Input
                        && in_array($column, [TechRiderPatchColumn::Name, TechRiderPatchColumn::Microphone], true),
                ],
                $columns,
            ),
            'rows' => $rows,
        ];
    }

    /**
     * The columns #1466 added belong to one direction, as in the editor's DIRECTION_LAYOUTS, and print
     * only when a row fills them, so a list that uses none prints as it did before them.
     *
     * @param list<TechRiderPatchRow> $rows the table's own rows
     */
    private static function printsPatchColumn(TechRiderPatchColumn $column, TechRiderPatchDirection $direction, array $rows): bool
    {
        return match ($column) {
            TechRiderPatchColumn::Stand => $direction === TechRiderPatchDirection::Input
                && array_any($rows, static fn (TechRiderPatchRow $row): bool => $row->stand !== null),
            TechRiderPatchColumn::PhantomPower => $direction === TechRiderPatchDirection::Input
                && array_any($rows, static fn (TechRiderPatchRow $row): bool => $row->phantomPower),
            TechRiderPatchColumn::MonitorType => $direction === TechRiderPatchDirection::Output
                && array_any($rows, static fn (TechRiderPatchRow $row): bool => $row->monitorType !== null),
            TechRiderPatchColumn::Channel,
            TechRiderPatchColumn::Name,
            TechRiderPatchColumn::Microphone,
            TechRiderPatchColumn::Routing,
            TechRiderPatchColumn::Colour => true,
        };
    }

    /**
     * The provider prints as its name: the venue reads « L'organisateur », not a stored value.
     *
     * @return array<string, mixed>
     */
    private function backlineViewModel(TechRiderItem $item): array
    {
        $rows = $item->backlineRows->toArray();
        usort($rows, static fn (TechRiderBacklineRow $a, TechRiderBacklineRow $b): int => $a->position <=> $b->position);

        return [
            'rows' => array_map(fn (TechRiderBacklineRow $row): array => [
                'quantity' => $row->quantity,
                'name' => $row->name,
                'provided_by' => $row->providedBy->trans($this->translator),
                'note' => $row->note,
            ], $rows),
            'columns' => array_map(fn (TechRiderBacklineColumn $column): string => $column->trans($this->translator), TechRiderBacklineColumn::cases()),
        ];
    }

    /**
     * @param list<string>                   $assets
     * @param array<string, list<list<int>>> $channelsByElement
     *
     * @return array<string, mixed>
     */
    private function stagePlotViewModel(TechRiderItem $item, string $workspace, array &$assets, array $channelsByElement): array
    {
        $layout = $this->stagePlotLayout->layout($item->content ?? [], $workspace, $channelsByElement);
        array_push($assets, ...$layout['assets']);

        return $layout['view'];
    }

    /**
     * The input channels each plot element has in the patch lists the document prints (#1466): one
     * group per list that gives it some, in print order, since each list numbers its own channels
     * (#1486). A row whose element is gone is never looked up.
     *
     * @param list<TechRiderItem> $items from printedItems()
     *
     * @return array<string, list<list<int>>>
     */
    private function inputChannelsByElement(array $items): array
    {
        $groups = [];
        foreach ($items as $item) {
            if ($item->type !== TechRiderItemType::PatchList) {
                continue;
            }

            $channels = [];
            foreach ($item->patchRows as $row) {
                if ($row->direction === TechRiderPatchDirection::Input && $row->elementId !== null) {
                    $channels[$row->elementId] = [...$channels[$row->elementId] ?? [], ...$row->channels()];
                }
            }
            foreach ($channels as $elementId => $elementChannels) {
                $groups[$elementId][] = $elementChannels;
            }
        }

        return $groups;
    }

    /**
     * The lines come from TechRiderContactsRenderer rather than being formatted here, so the document
     * a venue receives says exactly what the band proof read on screen.
     *
     * @return array<string, mixed>
     */
    private function contactsViewModel(TechRiderItem $item): array
    {
        $showEmails = ($item->content['showEmails'] ?? false) === true;
        $rendered = $this->contactsRenderer->render($item->techRider->bandSpace, $showEmails);

        return [
            'lines' => $rendered['lines'],
            'emails' => $rendered['emails'],
            // The note is not part of the API's contacts block, so it is read straight from content.
            'note_html' => $this->tipTapRenderer->render(
                is_array($item->content['note'] ?? null) ? $item->content['note'] : null,
            ),
        ];
    }

    /**
     * @param list<array<string, mixed>> $items
     */
    private function renderHtml(TechRider $rider, array $items, bool $withHeader, string $generatedAt): string
    {
        return $this->twig->render('pdf/tech_rider/rider.html.twig', [
            'rider' => $rider,
            'items' => $items,
            'with_header' => $withHeader,
            'words' => [
                'issued_on' => $this->translator->trans('band_space.tech_rider.pdf.issued_on', ['date' => $generatedAt]),
                'to_specify' => $this->translator->trans('band_space.tech_rider.pdf.to_specify'),
                'patch_list_empty' => $this->translator->trans('band_space.tech_rider.pdf.patch_list_empty'),
                'contacts_empty' => $this->translator->trans('band_space.tech_rider.pdf.contacts_empty'),
                'stage_plot_empty' => $this->translator->trans('band_space.tech_rider.pdf.stage_plot_empty'),
            ],
            'font_family' => self::FONT_FAMILY,
            'font_regular_file' => self::FONT_REGULAR_FILE,
            'font_bold_file' => self::FONT_BOLD_FILE,
        ]);
    }
}
