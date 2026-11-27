<?php

namespace App\Livewire\Calendar;

use App\Services\CalendarEvents;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use Livewire\Component;

class Index extends Component
{
    #[Url(except: 'month')]
    public string $view = 'month';

    #[Url(except: '')]
    public string $date = '';

    /** @var list<string> */
    #[Url(except: [])]
    public array $types = [];

    public function mount(CalendarEvents $calendar): void
    {
        abort_if($calendar->availableTypes(Auth::user()) === [], 403);

        if (! in_array($this->view, ['month', 'week', 'agenda'], true)) {
            $this->view = 'month';
        }
    }

    public function previous(): void
    {
        $this->date = $this->shift(-1)->toDateString();
    }

    public function next(): void
    {
        $this->date = $this->shift(1)->toDateString();
    }

    public function today(): void
    {
        $this->date = '';
    }

    public function showDay(string $date): void
    {
        $this->date = $date;
        $this->view = 'agenda';
    }

    protected function current(): CarbonImmutable
    {
        try {
            return $this->date !== '' ? CarbonImmutable::createFromFormat('!Y-m-d', $this->date) : CarbonImmutable::today();
        } catch (\Throwable) {
            return CarbonImmutable::today();
        }
    }

    protected function shift(int $direction): CarbonImmutable
    {
        return match ($this->view) {
            'week' => $this->current()->addWeeks($direction),
            'agenda' => $this->current()->addDays(30 * $direction),
            default => $this->current()->startOfMonth()->addMonths($direction),
        };
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    protected function range(): array
    {
        $current = $this->current();

        return match ($this->view) {
            'week' => [$current->startOfWeek(CarbonImmutable::MONDAY), $current->endOfWeek(CarbonImmutable::SUNDAY)->startOfDay()],
            'agenda' => [$current, $current->addDays(29)],
            default => [$current->startOfMonth()->startOfWeek(CarbonImmutable::MONDAY), $current->endOfMonth()->endOfWeek(CarbonImmutable::SUNDAY)->startOfDay()],
        };
    }

    public function render(CalendarEvents $calendar): View
    {
        $user = Auth::user();
        [$from, $to] = $this->range();
        $available = $calendar->availableTypes($user);
        $selected = array_values(array_intersect($this->types, $available));

        $events = $calendar->between($user, $from, $to, $selected ?: null);

        return view('livewire.calendar.index', [
            'current' => $this->current(),
            'from' => $from,
            'to' => $to,
            'events' => $events->groupBy(fn ($e) => $e['date']->toDateString()),
            'total' => $events->count(),
            'available' => array_intersect_key(CalendarEvents::types(), array_flip($available)),
            'colors' => CalendarEvents::colors(),
            'heading' => $this->view === 'month'
                ? $this->current()->isoFormat('MMMM YYYY')
                : $from->isoFormat('ll').' – '.$to->isoFormat('ll'),
        ])->title(__('Calendar'));
    }
}
