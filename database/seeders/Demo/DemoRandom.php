<?php

namespace Database\Seeders\Demo;

use Random\Engine\Mt19937;
use Random\Randomizer;

/** Seeded random source: the same seed always gives the same sequence. */
class DemoRandom
{
    private Randomizer $r;

    public function __construct(int $seed)
    {
        $this->r = new Randomizer(new Mt19937($seed));
    }

    public function int(int $min, int $max): int
    {
        return $this->r->getInt($min, $max);
    }

    public function float(): float
    {
        return $this->r->getInt(0, 999_999) / 1_000_000;
    }

    public function chance(float $p): bool
    {
        return $this->float() < $p;
    }

    /**
     * @template T
     *
     * @param  array<int|string, T>  $items
     * @return T
     */
    public function pick(array $items): mixed
    {
        $items = array_values($items);

        return $items[$this->int(0, count($items) - 1)];
    }

    /** @param array<string|int, float|int> $weights key => weight */
    public function weighted(array $weights): string|int
    {
        $total = array_sum($weights);
        $x = $this->float() * $total;
        foreach ($weights as $key => $w) {
            $x -= $w;
            if ($x < 0) {
                return $key;
            }
        }

        return array_key_last($weights);
    }

    /** Fisher-Yates with this generator. */
    public function shuffle(array $items): array
    {
        $items = array_values($items);
        for ($i = count($items) - 1; $i > 0; $i--) {
            $j = $this->int(0, $i);
            [$items[$i], $items[$j]] = [$items[$j], $items[$i]];
        }

        return $items;
    }
}
