<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Pages\SystemInfo;

use App\Modules\Admin\Data\SystemInformationData;
use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Enums\MonitoringReportType;
use App\Modules\Admin\Filament\Concerns\HasPageDescription;
use App\Modules\Admin\Filament\Pages\Health\Pages\ViewHealthCheck;
use App\Modules\Admin\Filament\Resources\MonitoringReports\Actions\RequestReportAction;
use App\Modules\Admin\Services\SystemInformation;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\App;
use Illuminate\Support\HtmlString;
use Override;

/**
 * The system page (`/admin/system-info`): first the services, with a summary and one card each, then the technical
 * sheet with the versions, environment, drivers and cached files, one bordered box per group. It only reads:
 * `SystemInformation` gathers everything, once per render.
 *
 * @phpstan-import-type SystemInformationRow from SystemInformationData
 *
 * @phpstan-type ServiceCard array{key: string, label: string, description: string, icon: Heroicon, status: array{label: string, tone: string, icon: Heroicon}, checkedAt: string|null, problem: string|null, url: string|null}
 * @phpstan-type ServicesOverview array{heading: string, description: string, tone: string, icon: Heroicon, cards: list<ServiceCard>}
 * @phpstan-type SheetGroup array{key: string, label: string, description: string, icon: Heroicon, rows: list<SystemInformationRow>}
 */
class SystemInfo extends Page
{
    use HasPageDescription;

    /**
     * The command that generates the cached files, shown as code in the hint of the technical sheet.
     */
    public const string OPTIMIZE_COMMAND = 'php artisan optimize';

    private const string TEXTS = 'admin/system-info';

    /**
     * The icon of each service card.
     *
     * @var array<string, Heroicon>
     */
    private const array SERVICE_ICONS = [
        'reverb' => Heroicon::OutlinedSignal,
        'horizon' => Heroicon::OutlinedQueueList,
    ];

    /**
     * The icon of each box of the technical sheet.
     *
     * @var array<string, Heroicon>
     */
    private const array GROUP_ICONS = [
        'versions' => Heroicon::OutlinedCodeBracket,
        'environment' => Heroicon::OutlinedServerStack,
        'drivers' => Heroicon::OutlinedPuzzlePiece,
        'optimization' => Heroicon::OutlinedBolt,
    ];

    /**
     * The groups of this render, read once.
     *
     * @var list<SystemInformationData>|null
     */
    private ?array $groups = null;

    #[Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedServerStack;

    #[Override]
    protected static ?string $slug = 'system-info';

    #[Override]
    protected string $view = 'admin::filament.system-info.system-info';

    #[Override]
    public function getTitle(): string
    {
        return TranslatedText::of('admin/system-info.title');
    }

    #[Override]
    public function getSubheading(): HtmlString
    {
        return self::pageDescription(TranslatedText::of('admin/system-info.description'));
    }

    #[Override]
    public static function getNavigationGroup(): string
    {
        return TranslatedText::of('admin/monitoring.navigation_group');
    }

    #[Override]
    public static function getNavigationLabel(): string
    {
        return TranslatedText::of('admin/system-info.navigation_label');
    }

    public static function canAccess(): bool
    {
        $authenticatedUser = Filament::auth()->user();

        return $authenticatedUser instanceof User
            && $authenticatedUser->can(AdminPermission::AdminMonitoringView->value);
    }

    /**
     * The services block: the summary line with its tone and icon, and one card per service with its state, when it
     * was checked, its problem and the link to its health check.
     *
     * @return ServicesOverview
     */
    public function services(): array
    {
        $systemInformationData = $this->group('services');
        $summary = resolve(SystemInformation::class)->servicesSummary($systemInformationData);
        $cards = array_map($this->serviceCard(...), $systemInformationData->rows);

        if (! $summary['hasData']) {
            return [...$this->summaryLine('no_data', 'gray', Heroicon::OutlinedClock, []), 'cards' => $cards];
        }

        if ($summary['withProblems'] === []) {
            return [
                ...$this->summaryLine('all_healthy', 'success', Heroicon::OutlinedCheckCircle, ['count' => $summary['healthy']], $summary['healthy']),
                'cards' => $cards,
            ];
        }

        $problemCount = \count($summary['withProblems']);
        $isFailing = \in_array(SystemInformationData::TONE_DANGER, array_column($systemInformationData->rows, 'tone'), true);

        return [
            'heading' => trans_choice(self::TEXTS.'.services.with_problems', $problemCount, ['problems' => $problemCount, 'count' => $summary['total']]),
            'description' => trans_choice(self::TEXTS.'.services.with_problems_description', $problemCount, ['names' => implode(', ', $summary['withProblems'])]),
            'tone' => $isFailing ? 'danger' : 'warning',
            'icon' => $isFailing ? Heroicon::OutlinedXCircle : Heroicon::OutlinedExclamationTriangle,
            'cards' => $cards,
        ];
    }

    /**
     * The boxes of the technical sheet, every group but the services, in their order, each with what it holds.
     *
     * @return list<SheetGroup>
     */
    public function sheet(): array
    {
        $sheet = [];

        foreach ($this->groups() as $systemInformationData) {
            if ($systemInformationData->key === 'services') {
                continue;
            }

            $sheet[] = [
                'key' => $systemInformationData->key,
                'label' => $systemInformationData->label,
                'description' => TranslatedText::of(self::TEXTS.'.sheet.descriptions.'.$systemInformationData->key),
                'icon' => self::GROUP_ICONS[$systemInformationData->key] ?? Heroicon::OutlinedInformationCircle,
                'rows' => $systemInformationData->rows,
            ];
        }

        return $sheet;
    }

    /**
     * Whether the application runs locally, where a debug mode on and files out of the cache are normal.
     */
    public function isLocalEnvironment(): bool
    {
        return App::isLocal();
    }

    /**
     * Whether to suggest generating the cached files: in production, when any of them is missing.
     */
    public function suggestsOptimizing(): bool
    {
        return App::isProduction() && \in_array(
            SystemInformationData::TONE_WARNING,
            array_column($this->group('optimization')->rows, 'tone'),
            true,
        );
    }

    /**
     * @return list<SystemInformationData>
     */
    private function groups(): array
    {
        return $this->groups ??= resolve(SystemInformation::class)->groups();
    }

    private function group(string $key): SystemInformationData
    {
        foreach ($this->groups() as $systemInformationData) {
            if ($systemInformationData->key === $key) {
                return $systemInformationData;
            }
        }

        return new SystemInformationData($key, '', []);
    }

    /**
     * @param  array<string, int>  $replace
     * @return array{heading: string, description: string, tone: string, icon: Heroicon}
     */
    private function summaryLine(string $key, string $tone, Heroicon $heroicon, array $replace, ?int $count = null): array
    {
        return [
            'heading' => $count === null ? TranslatedText::of(self::TEXTS.".services.{$key}") : trans_choice(self::TEXTS.".services.{$key}", $count, $replace),
            'description' => TranslatedText::of(self::TEXTS.".services.{$key}_description"),
            'tone' => $tone,
            'icon' => $heroicon,
        ];
    }

    /**
     * @param  SystemInformationRow  $row
     * @return ServiceCard
     */
    private function serviceCard(array $row): array
    {
        $checkName = SystemInformation::SERVICE_CHECKS[$row['key']] ?? null;
        $problem = $row['problemSince'] === null ? null : TranslatedText::of(self::TEXTS.'.services.problem_since', [
            'message' => $row['message'] ?? $row['value'],
            'since' => $row['problemSince']->diffForHumans(),
        ]);

        return [
            'key' => $row['key'],
            'label' => $row['label'],
            'description' => TranslatedText::of(self::TEXTS.".services.descriptions.{$row['key']}"),
            'icon' => self::SERVICE_ICONS[$row['key']] ?? Heroicon::OutlinedServer,
            'status' => ['label' => $row['value'], 'tone' => $this->badgeColor($row['tone']), 'icon' => $this->statusIcon($row['tone'])],
            'checkedAt' => $row['checkedAt'] === null ? null : TranslatedText::of(self::TEXTS.'.checked_at', ['date' => $row['checkedAt']->diffForHumans()]),
            'problem' => $problem,
            'url' => $checkName === null ? null : ViewHealthCheck::getUrl(['check' => $checkName]),
        ];
    }

    private function badgeColor(string $tone): string
    {
        return $tone === SystemInformationData::TONE_NEUTRAL ? 'gray' : $tone;
    }

    private function statusIcon(string $tone): Heroicon
    {
        return match ($tone) {
            SystemInformationData::TONE_SUCCESS => Heroicon::CheckCircle,
            SystemInformationData::TONE_WARNING => Heroicon::ExclamationTriangle,
            SystemInformationData::TONE_DANGER => Heroicon::XCircle,
            default => Heroicon::QuestionMarkCircle,
        };
    }

    /**
     * @return list<Action>
     */
    #[Override]
    protected function getHeaderActions(): array
    {
        return [
            RequestReportAction::make(MonitoringReportType::System),
        ];
    }
}
