<?php

namespace App\Livewire;

use App\Enums\RegattaType;
use App\Services\SeasonCalendar;
use App\Services\SeasonContext;
use Livewire\Attributes\Computed;
use Livewire\Component;

class RegattasCalendar extends Component
{
    /** Выбранный год (сезон) */
    public ?int $year = null;

    /** Показывать ли селект выбора года */
    public bool $showSelector = true;

    /**
     * Сплошная лента через все сезоны вместо одного года (главная):
     * селектор года в этом режиме не показывается.
     */
    public bool $continuous = false;

    public function mount(?int $year = null): void
    {
        // Если год передан явно — используем его, иначе текущий сезон
        // (в межсезонье — последний сезон с регатами, см. SeasonContext).
        $this->year = $year ?? app(SeasonContext::class)->current()?->year ?? (int) now()->format('Y');
    }

    /** Установить год и перезагрузить данные */
    public function setYear(?int $year): void
    {
        $this->year = $year;
        // В Livewire v3 свойства с #[Computed] сбросятся автоматически при изменении $this->year
    }

    /** Список доступных годов */
    #[Computed]
    public function years(): array
    {
        // Ключ === значение года, чтобы custom-select передавал в wire:model
        // сам год, а не индекс элемента массива.
        return app(SeasonContext::class)->yearOptions();
    }

    /**
     * Регаты сезона, сгруппированные по месяцам.
     *
     * Сборка событий — в App\Services\SeasonCalendar: в календарь попадают два
     * источника, регаты ассоциации и регаты за рубежом (ТЗ 3-го этапа, п. 7).
     */
    #[Computed]
    public function months(): array
    {
        $calendar = app(SeasonCalendar::class);

        return $this->continuous
            ? $calendar->timeline()
            : $calendar->months($this->year);
    }

    /**
     * Легенда календаря — типы соревнований плюс зарубежные регаты.
     *
     * Цвет в календаре означает тип регаты, поэтому легенда собирается из
     * RegattaType, а не перечисляется в шаблоне: добавится тип — появится
     * и пункт легенды, и фильтр.
     *
     * @return list<array{type: string, label: string, background_class: string}>
     */
    #[Computed]
    public function legend(): array
    {
        $items = array_map(fn (RegattaType $type): array => [
            'type' => $type->value,
            'label' => $type->getLabel(),
            'background_class' => $type->backgroundClass(),
        ], RegattaType::cases());

        $items[] = [
            'type' => SeasonCalendar::FOREIGN_TYPE,
            'label' => 'За рубежом',
            'background_class' => 'bg-[#7B5FC4]',
        ];

        return $items;
    }

    public function render()
    {
        // В Livewire v3 к Computed-свойствам в render обращаются как к динамическим свойствам:
        return view('livewire.regattas-calendar', [
            'years' => $this->years,   // вызывает метод years()
            'months' => $this->months, // вызывает метод months()
            'legend' => $this->legend,
            'downloadYear' => app(SeasonCalendar::class)->pdfYear($this->continuous ? null : $this->year),
        ]);
    }
}
