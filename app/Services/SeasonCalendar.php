<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\RegattaStatus;
use App\Models\ForeignRegatta;
use App\Models\Regatta;
use Illuminate\Support\Collection;

/**
 * Календарь регат сезона, разложенный по месяцам.
 *
 * Один календарь на два источника: соревновательные регаты ассоциации
 * (`regattas`) и регаты за рубежом раздела «Услуги» (`foreign_regattas`) — по
 * ТЗ 3-го этапа (п. 7) зарубежные регаты «также попадают в общий календарь
 * регат сезона», и из календаря ведут в свою карточку.
 *
 * Живёт в сервисе, а не в Livewire-компоненте: компонент отвечает за выбор
 * года и рендер, данные собираются здесь.
 */
final class SeasonCalendar
{
    /** Статус-маркер зарубежных регат: отдельный цвет и пункт легенды. */
    public const FOREIGN_STATUS = 'foreign';

    /**
     * Маркер типа для зарубежных регат.
     *
     * Цвет в календаре теперь означает тип соревнования, а зарубежные регаты
     * контентные и в RegattaType не входят — поэтому у них собственный маркер,
     * сохраняющий их прежний фиолетовый цвет и пункт легенды.
     */
    public const FOREIGN_TYPE = 'foreign';

    private const MONTH_NAMES = [
        1 => 'Январь', 2 => 'Февраль', 3 => 'Март',
        4 => 'Апрель', 5 => 'Май', 6 => 'Июнь',
        7 => 'Июль', 8 => 'Август', 9 => 'Сентябрь',
        10 => 'Октябрь', 11 => 'Ноябрь', 12 => 'Декабрь',
    ];

    /** Год PDF: после завершения регат текущего года — следующий, архивный выбор сохраняется. */
    public function pdfYear(?int $year = null): int
    {
        $currentYear = now()->year;

        if ($year !== null && $year !== $currentYear) {
            return $year;
        }

        $hasRemainingRegattas = Regatta::query()
            ->whereHas('season', fn ($query) => $query->where('year', $currentYear))
            ->whereNotIn('regatta_status', [
                RegattaStatus::Finished,
                RegattaStatus::Cancelled,
                RegattaStatus::Postponed,
            ])
            ->get(['date_end', 'time_end'])
            ->contains(fn (Regatta $regatta): bool => ! $regatta->isFinished());

        return $hasRemainingRegattas ? $currentYear : $currentYear + 1;
    }

    /**
     * Месяцы года, в которых есть хотя бы одно соревнование.
     *
     * @return list<array{name: string, year: int|null, is_current: bool, events: list<array<string, mixed>>}>
     */
    public function months(?int $year = null): array
    {
        $events = $this->events($year)->groupBy('month');

        $currentMonth = (int) now()->format('n');

        $months = [];

        foreach (self::MONTH_NAMES as $number => $name) {
            $monthEvents = $events->get($number);

            if ($monthEvents === null || $monthEvents->isEmpty()) {
                continue;
            }

            $months[] = $this->month($name, $year, $number === $currentMonth, $monthEvents);
        }

        return $months;
    }

    /**
     * Сплошная лента месяцев через все сезоны — для главной, где календарь
     * листается без переключателя года.
     *
     * Лента содержит только месяцы, в которых есть хотя бы одна регата.
     * Пустые сезоны и месяцы в неё не попадают. Месяц события берётся
     * по дате начала, а не по сезону, — карточка «Январь 2027» показывает
     * ровно январь 2027-го.
     *
     * @return list<array{name: string, year: int|null, is_current: bool, events: list<array<string, mixed>>}>
     */
    public function timeline(): array
    {
        $events = $this->events(null);

        $currentYear = (int) now()->format('Y');
        $currentMonth = (int) now()->format('n');

        $years = $events->pluck('year')->push($currentYear);
        $byMonth = $events->groupBy(fn (array $event): string => $event['year'].'-'.$event['month']);

        $months = [];

        foreach (range($years->min(), $years->max()) as $year) {
            foreach (self::MONTH_NAMES as $number => $name) {
                $monthEvents = $byMonth->get($year.'-'.$number);

                if ($monthEvents === null || $monthEvents->isEmpty()) {
                    continue;
                }

                $months[] = $this->month(
                    $name,
                    $year,
                    $year === $currentYear && $number === $currentMonth,
                    $monthEvents,
                );
            }
        }

        return $months;
    }

    /**
     * События обоих источников, отсортированные по дате начала.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function events(?int $year): Collection
    {
        return $this->regattaEvents($year)
            ->concat($this->foreignRegattaEvents($year))
            ->sortBy('sort_date');
    }

    /**
     * @param  Collection<int, array<string, mixed>>|null  $events
     * @return array{name: string, year: int|null, is_current: bool, events: list<array<string, mixed>>}
     */
    private function month(string $name, ?int $year, bool $isCurrent, ?Collection $events): array
    {
        return [
            'name' => $name,
            'year' => $year,
            'is_current' => $isCurrent,
            'events' => $events ? $events->values()->all() : [],
        ];
    }

    /** @return Collection<int, array<string, mixed>> */
    private function regattaEvents(?int $year): Collection
    {
        return Regatta::query()
            ->when($year, fn ($query) => $query->whereHas('season', fn ($season) => $season->where('year', $year)))
            ->withCount(['documents' => fn ($query) => $query->whereNotNull('url')->where('url', '!=', '')])
            ->orderBy('date_start')
            ->get()
            ->map(fn (Regatta $regatta): array => [
                'year' => (int) $regatta->date_start->format('Y'),
                'month' => (int) $regatta->date_start->format('n'),
                'sort_date' => $regatta->date_start->toDateString(),
                'id' => $regatta->id,
                'external_id' => $regatta->external_id,
                'date' => $regatta->dateRange(),
                'title' => $regatta->name,
                'city' => $regatta->location,
                'status' => $regatta->regatta_status->value,
                'type' => $regatta->type->value,
                'type_label' => $regatta->type->getLabel(),
                'background_class' => $regatta->type->backgroundClass(),
                // Прошедшие регаты в текстовом календаре гасим цветом шрифта.
                'is_past' => $regatta->isFinished(),
                'postponed_to' => $regatta->postponed_to_date?->isoFormat('LL'),
                'postponed_note' => $regatta->postponed_note,
                'url' => route('competition-details', $regatta),
                'has_documents' => $regatta->documents_count > 0,
                'documents_url' => route('regatta.documents.download', $regatta),
                'can_join' => $regatta->isOpenForRegistration(),
                'is_foreign' => false,
            ]);
    }

    /**
     * Зарубежные регаты.
     *
     * Заявок команд, документов и рейтинга у них нет, поэтому в календаре
     * остаётся только ссылка в карточку услуги.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function foreignRegattaEvents(?int $year): Collection
    {
        return ForeignRegatta::query()
            ->published()
            ->when($year, fn ($query) => $query->ofSeasonYear($year))
            ->orderBy('date_start')
            ->get()
            ->map(fn (ForeignRegatta $regatta): array => [
                'year' => (int) $regatta->date_start->format('Y'),
                'month' => (int) $regatta->date_start->format('n'),
                'sort_date' => $regatta->date_start->toDateString(),
                'id' => $regatta->id,
                'external_id' => null,
                'date' => $regatta->dateRange(),
                'title' => $regatta->title,
                'city' => $regatta->placeLabel(),
                'status' => self::FOREIGN_STATUS,
                'type' => self::FOREIGN_TYPE,
                'type_label' => 'За рубежом',
                'background_class' => 'bg-[#7B5FC4]',
                'is_past' => $regatta->date_end
                    ? $regatta->date_end->isPast()
                    : $regatta->date_start->isPast(),
                'postponed_to' => null,
                'postponed_note' => null,
                'url' => $regatta->publicUrl(),
                'has_documents' => false,
                'documents_url' => null,
                'can_join' => false,
                'is_foreign' => true,
            ]);
    }
}
