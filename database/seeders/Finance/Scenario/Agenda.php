<?php

declare(strict_types=1);

namespace Database\Seeders\Finance\Scenario;

use Carbon\CarbonImmutable;
use Closure;

/** O que ficou combinado para outro dia. O que vence depois de hoje nunca roda: é o que aparece em aberto na tela. */
final class Agenda
{
    private const HOLIDAYS = ['01-01', '04-21', '05-01', '09-07', '10-12', '11-02', '11-15', '12-25'];

    /** @var array<string,list<Closure(CarbonImmutable): mixed>> */
    private array $tasks = [];

    /** @param Closure(CarbonImmutable): mixed $task */
    public function on(CarbonImmutable $day, Closure $task): void
    {
        $this->tasks[$this->businessDay($day)->toDateString()][] = $task;
    }

    public function run(CarbonImmutable $day): void
    {
        $key = $day->toDateString();
        // Uma tarefa pode marcar outra para o mesmo dia.
        for ($position = 0; isset($this->tasks[$key][$position]); $position++) {
            $this->tasks[$key][$position]($day);
        }
        unset($this->tasks[$key]);
    }

    public function businessDay(CarbonImmutable $day): CarbonImmutable
    {
        while (! $this->opensBank($day)) {
            $day = $day->addDay();
        }

        return $day;
    }

    public function opensBank(CarbonImmutable $day): bool
    {
        return ! $day->isWeekend() && ! $this->holiday($day);
    }

    public function opensStore(CarbonImmutable $day): bool
    {
        return ! $day->isSunday() && ! $this->holiday($day);
    }

    /** Data escrita em português: por padrão, o nome do mês. */
    public static function text(CarbonImmutable $day, string $format = 'F'): string
    {
        return $day->settings(['locale' => 'pt_BR'])->translatedFormat($format);
    }

    private function holiday(CarbonImmutable $day): bool
    {
        return in_array($day->format('m-d'), self::HOLIDAYS, true);
    }
}
