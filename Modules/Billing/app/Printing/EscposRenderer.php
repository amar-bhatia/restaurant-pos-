<?php

namespace Modules\Billing\Printing;

use Mike42\Escpos\PrintConnectors\NetworkPrintConnector;
use Mike42\Escpos\PrintConnectors\PrintConnector;
use Mike42\Escpos\PrintConnectors\WindowsPrintConnector;
use Mike42\Escpos\Printer as Escpos;
use Modules\Setup\Models\Printer;

/** Sends a Document to a thermal printer as ESC/POS commands. */
class EscposRenderer
{
    public function print(Document $document, Printer $printer, int $copies = 1): void
    {
        for ($i = 0; $i < max(1, $copies); $i++) {
            $this->render($document, $this->connect($printer));
        }
    }

    public function render(Document $document, PrintConnector $connector): void
    {
        $escpos = new Escpos($connector);

        try {
            foreach ($document->ops as $op) {
                match ($op[0]) {
                    'text' => $this->text($escpos, ...array_slice($op, 1)),
                    'feed' => $escpos->feed($op[1]),
                    'cut' => $escpos->cut(),
                    'drawer' => $escpos->pulse(),
                };
            }
        } finally {
            $escpos->close();
        }
    }

    /** Opens a connection to the printer (3 s timeout, so a switched-off printer does not stall billing). Overridden in tests. */
    public function connect(Printer $printer): PrintConnector
    {
        return $printer->connection === 'network'
            ? new NetworkPrintConnector($printer->address, $printer->port ?: 9100, 3)
            : new WindowsPrintConnector($printer->address);
    }

    protected function text(Escpos $escpos, string $text, string $align, bool $bold, bool $large): void
    {
        $escpos->setJustification(match ($align) {
            'center' => Escpos::JUSTIFY_CENTER,
            'right' => Escpos::JUSTIFY_RIGHT,
            default => Escpos::JUSTIFY_LEFT,
        });
        $escpos->setEmphasis($bold);
        $escpos->setTextSize($large ? 2 : 1, $large ? 2 : 1);
        // Thermal printers use a code page without ₹; keep tickets to plain characters.
        $escpos->text(str_replace(['₹', '–', '—', '’'], ['Rs ', '-', '-', "'"], $text)."\n");
        $escpos->setTextSize(1, 1);
        $escpos->setEmphasis(false);
    }
}
