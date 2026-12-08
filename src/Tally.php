<?php

namespace GlpiPlugin\Painelmanutencao;

/**
 * Contagem de manutenções por situação e os indicadores que saem dela.
 */
final class Tally
{
    /** @var array<string, int> */
    private array $counts = [];

    public function add(Situation $situation): void
    {
        $this->counts[$situation->value] = $this->count($situation->value) + 1;
    }

    public function merge(self $other): void
    {
        foreach ($other->counts as $situation => $count) {
            $this->counts[$situation] = $this->count($situation) + $count;
        }
    }

    public function count(string $situation): int
    {
        return $this->counts[$situation] ?? 0;
    }

    /** Todas as preventivas do período, inclusive as que ainda vão virar chamado. */
    public function planned(): int
    {
        return $this->due() + $this->waiting();
    }

    public function executed(): int
    {
        return $this->count('on_time') + $this->count('late');
    }

    public function violated(): int
    {
        return $this->count('missed') + $this->count('late');
    }

    /** Ainda podem ser cumpridas no prazo. */
    public function waiting(): int
    {
        return $this->count('open') + $this->count('planned');
    }

    /** Já têm resultado: executadas ou com prazo vencido. */
    public function due(): int
    {
        return $this->count('on_time') + $this->violated();
    }

    /** % executado no prazo entre as que já têm resultado. Arredonda para baixo: 100% é só 100%. */
    public function adherence(): ?int
    {
        return $this->due() > 0 ? intdiv(100 * $this->count('on_time'), $this->due()) : null;
    }

    public function corrective(): int
    {
        return $this->count('corrective_done') + $this->count('corrective_open');
    }

    public function isEmpty(): bool
    {
        return $this->counts === [];
    }
}
