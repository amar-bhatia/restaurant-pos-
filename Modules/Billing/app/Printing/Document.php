<?php

namespace Modules\Billing\Printing;

/**
 * A printer-independent ticket: a list of lines laid out for a given paper width.
 * Rendered to ESC/POS for thermal printers, or to plain text for previews and tests.
 */
class Document
{
    /** @var list<array> */
    public array $ops = [];

    public function __construct(public int $columns = 48) {}

    /** 80 mm paper fits 48 characters per line in the standard font; 58 mm fits 32. */
    public static function forPaper(int $paperWidth): self
    {
        return new self($paperWidth <= 58 ? 32 : 48);
    }

    public function text(string $text, string $align = 'left', bool $bold = false, bool $large = false): self
    {
        $this->ops[] = ['text', $text, $align, $bold, $large];

        return $this;
    }

    public function center(string $text, bool $bold = false, bool $large = false): self
    {
        return $this->text($text, 'center', $bold, $large);
    }

    /** Text on the left, value on the right, on one line. */
    public function row(string $left, string $right, bool $bold = false, bool $large = false): self
    {
        $width = $large ? intdiv($this->columns, 2) : $this->columns;
        $left = mb_strimwidth($left, 0, max(1, $width - mb_strwidth($right) - 1));
        $gap = max(1, $width - mb_strwidth($left) - mb_strwidth($right));

        $this->ops[] = ['text', $left.str_repeat(' ', $gap).$right, 'left', $bold, $large];

        return $this;
    }

    /** Fixed-width columns: [[text, width, 'left'|'right'], …]. The first column wraps onto more lines. */
    public function columns(array $cells, bool $bold = false): self
    {
        $first = array_shift($cells);
        $restWidth = array_sum(array_column($cells, 1));
        $firstWidth = $this->columns - $restWidth;
        $wrapped = $this->wrap((string) $first[0], $firstWidth);

        foreach ($wrapped as $i => $part) {
            $line = str_pad($part, $firstWidth + strlen($part) - mb_strwidth($part));
            foreach ($cells as [$text, $width, $align]) {
                $text = $i === 0 ? mb_strimwidth((string) $text, 0, $width) : '';
                $line .= $align === 'right' ? str_pad($text, $width, ' ', STR_PAD_LEFT) : str_pad($text, $width);
            }
            $this->ops[] = ['text', rtrim($line), 'left', $bold, false];
        }

        return $this;
    }

    public function rule(string $char = '-'): self
    {
        $this->ops[] = ['text', str_repeat($char, $this->columns), 'left', false, false];

        return $this;
    }

    public function feed(int $lines = 1): self
    {
        $this->ops[] = ['feed', $lines];

        return $this;
    }

    public function cut(): self
    {
        $this->ops[] = ['cut'];

        return $this;
    }

    public function openDrawer(): self
    {
        $this->ops[] = ['drawer'];

        return $this;
    }

    /** Plain-text rendering (previews, tests, logs). */
    public function toText(): string
    {
        $out = [];
        foreach ($this->ops as $op) {
            if ($op[0] === 'text') {
                [, $text, $align] = $op;
                $width = $op[4] ? intdiv($this->columns, 2) : $this->columns;
                $out[] = match ($align) {
                    'center' => str_pad($text, $width, ' ', STR_PAD_BOTH),
                    'right' => str_pad($text, $width, ' ', STR_PAD_LEFT),
                    default => $text,
                };
            } elseif ($op[0] === 'feed') {
                array_push($out, ...array_fill(0, $op[1], ''));
            }
        }

        return implode("\n", array_map('rtrim', $out))."\n";
    }

    /** HTML for browser printing: same lines as the thermal ticket, monospace, one ticket per page. */
    public function toHtml(): string
    {
        $html = '';
        foreach ($this->ops as $op) {
            $html .= match ($op[0]) {
                'text' => sprintf('<div class="t-line t-%s%s%s">%s</div>', $op[2], $op[3] ? ' t-bold' : '', $op[4] ? ' t-large' : '', e($op[1]) ?: '&nbsp;'),
                'feed' => str_repeat('<div class="t-line">&nbsp;</div>', $op[1]),
                default => '',
            };
        }

        return sprintf('<div class="ticket" style="--cols: %d">%s</div>', $this->columns, $html);
    }

    /** @return list<string> */
    protected function wrap(string $text, int $width): array
    {
        $lines = explode("\n", wordwrap($text, max(1, $width - 1), "\n", true));

        return $lines ?: [''];
    }
}
