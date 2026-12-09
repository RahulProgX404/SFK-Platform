<?php

declare(strict_types=1);

namespace Modules\PartnerPortal\Application;

use Illuminate\Database\Eloquent\Model;
use Modules\Core\Application\Documents\Pdf\JapanesePdf;
use Modules\Core\Application\Files\Uploads;
use Modules\MasterData\Models\Partner;
use Modules\Sales\Domain\Sales\SaleChoices;
use Modules\Sales\Models\DeliveryNote;
use Modules\Sales\Models\Invoice;

/**
 * The PDF a customer downloads for a 納品書 / 請求書 (rule PP-02): the PDF the company attached to the document (PDF
 * field of APP_10 / APP_11 — what was actually sent) when there is one, else the document drawn from its data on A4
 * (Core JapanesePdf: no font file, the standard Japanese fonts of PDF) — header, addressee, the company with its
 * 登録番号 (BR-TX-08), the rows, and the totals per tax rate (BR-TX-04) or the statement figures (BR-SA-11).
 */
final class DocumentPdf
{
    private const ROWS_PER_PAGE = 18;

    private const LEFT = 15.0;

    private const WIDTH = 180.0;

    /** @return array{name: string, contents: string} */
    public function deliveryNote(Partner $partner, DeliveryNote $note): array
    {
        return $this->attached($note, '納品書_'.$note->number) ?? [
            'name' => '納品書_'.$note->number.'.pdf',
            'contents' => $this->draw('納品書', $partner->deliveryNoteAddressee(), $note, [
                ['No.', $note->number],
                ['納品日', $note->sold_on?->format('Y年n月j日') ?? ''],
            ], '下記の通り納品いたしました。', null),
        ];
    }

    /**
     * @param  array{billed: int, settled: int, remaining: int, due: \DateTimeImmutable|null}  $payment
     * @return array{name: string, contents: string}
     */
    public function invoice(Partner $partner, Invoice $invoice, array $payment): array
    {
        return $this->attached($invoice, '請求書_'.$invoice->number) ?? [
            'name' => '請求書_'.$invoice->number.'.pdf',
            'contents' => $this->draw('請求書', $partner->invoiceAddressee(), $invoice, [
                ['No.', $invoice->number],
                ['請求日', $invoice->invoiced_on?->format('Y年n月j日') ?? ''],
                ['締日', (string) $invoice->closing_day],
            ], '下記の通りご請求申し上げます。', [
                ['前回御請求額', (int) $invoice->previous_amount],
                ['ご入金額', (int) $invoice->received_amount],
                ['繰越金額', (int) $invoice->carried_amount],
                ['今回御買上額', (int) $invoice->subtotal],
                ['消費税額', (int) $invoice->tax_total],
                ['今回御請求額', (int) $invoice->billed_total],
            ], $payment['due']?->format('Y年n月j日')),
        ];
    }

    /**
     * The first attached PDF of the document that still exists.
     *
     * @return array{name: string, contents: string}|null
     */
    private function attached(Model $document, string $name): ?array
    {
        foreach ((array) $document->getAttribute('pdf_files') as $path) {
            if (! is_string($path) || ! str_ends_with(strtolower($path), '.pdf')) {
                continue;
            }
            $disk = Uploads::storage();
            if ($disk->exists($path)) {
                return ['name' => $name.'.pdf', 'contents' => (string) $disk->get($path)];
            }
        }

        return null;
    }

    /**
     * @param  array{name: string, postal_code: mixed, address: mixed}  $addressee
     * @param  list<array{0: string, 1: string}>  $meta
     * @param  list<array{0: string, 1: int}>|null  $statement
     */
    private function draw(string $title, array $addressee, DeliveryNote|Invoice $document, array $meta, string $lead, ?array $statement, ?string $due = null): string
    {
        $pdf = new JapanesePdf;
        $pdf->SetTitle($title.' '.$document->number, true);
        $lines = $document->lines;
        $pages = max(1, (int) ceil($lines->count() / self::ROWS_PER_PAGE));
        $breakdown = $document->taxBreakdown();

        for ($page = 0; $page < $pages; $page++) {
            $pdf->newPage(210, 297);
            $y = $this->header($pdf, $title, $addressee, $document, $meta, $lead, $page + 1, $pages);

            if ($page === 0 && $statement !== null) {
                $y = $this->statement($pdf, $y, $statement, $due);
            } elseif ($page === 0) {
                $y = $this->total($pdf, $y, '合計金額（税込）', $breakdown->subtotal() + $breakdown->tax());
            }

            $y = $this->rows($pdf, $y, $lines->slice($page * self::ROWS_PER_PAGE, self::ROWS_PER_PAGE)->values()->all());

            if ($page === $pages - 1) {
                $y = $this->totals($pdf, $y + 2, $breakdown->subtotals, $breakdown->taxes, $breakdown->subtotal(), $breakdown->tax());
                if (filled($document->notes)) {
                    $pdf->textBox(self::LEFT, $y + 3, self::WIDTH, max(8.0, min(20.0, 287 - $y - 3)), '備考：'.$document->notes, ['size' => 8.5, 'overflow' => 'wrap', 'valign' => 'top', 'border' => true]);
                }
            }
        }

        return $pdf->Output('S');
    }

    /**
     * @param  array{name: string, postal_code: mixed, address: mixed}  $addressee
     * @param  list<array{0: string, 1: string}>  $meta
     */
    private function header(JapanesePdf $pdf, string $title, array $addressee, DeliveryNote|Invoice $document, array $meta, string $lead, int $page, int $pages): float
    {
        $pdf->textBox(self::LEFT, 12, self::WIDTH, 12, $title, ['size' => 20, 'bold' => true, 'align' => 'center']);
        $pdf->SetDrawColor(5, 70, 126);
        $pdf->SetLineWidth(0.6);
        $pdf->Line(80, 25, 130, 25);
        if ($pages > 1) {
            $pdf->textBox(165, 12, 30, 6, $page.' / '.$pages, ['size' => 8, 'align' => 'right']);
        }

        // 宛先
        $postal = trim((string) ($document->postal_code ?: $addressee['postal_code']));
        $address = trim((string) ($document->address ?: $addressee['address']));
        $y = 32.0;
        if ($postal !== '') {
            $pdf->textBox(self::LEFT, $y, 100, 5, '〒'.$postal, ['size' => 9]);
            $y += 5;
        }
        if ($address !== '') {
            $pdf->textBox(self::LEFT, $y, 100, 10, $address, ['size' => 9, 'overflow' => 'wrap', 'valign' => 'top']);
            $y += 10;
        }
        $pdf->textBox(self::LEFT, $y + 2, 100, 9, $addressee['name'].'　御中', ['size' => 13, 'bold' => true]);
        $pdf->SetDrawColor(0, 0, 0);
        $pdf->SetLineWidth(0.3);
        $pdf->Line(self::LEFT, $y + 11.5, 115, $y + 11.5);

        // No. / 日付 (right)
        $my = 32.0;
        foreach ($meta as [$label, $value]) {
            $pdf->textBox(130, $my, 22, 5.5, $label, ['size' => 9, 'align' => 'right']);
            $pdf->textBox(153, $my, 42, 5.5, $value, ['size' => 9]);
            $my += 5.5;
        }

        // 発行元
        $company = (array) config('partner-portal.company');
        $cy = max($my + 4, 52.0);
        $pdf->textBox(130, $cy, 65, 7, (string) ($company['name'] ?? ''), ['size' => 12, 'bold' => true]);
        $cy += 7;
        foreach ([
            filled($company['postal_code'] ?? null) ? '〒'.$company['postal_code'] : null,
            $company['address'] ?? null,
            filled($company['phone'] ?? null) ? 'TEL '.$company['phone'].(filled($company['fax'] ?? null) ? '　FAX '.$company['fax'] : '') : null,
            '登録番号 '.($document->registration_number ?: SaleChoices::REGISTRATION_NUMBER),
        ] as $line) {
            if (filled($line)) {
                $pdf->textBox(130, $cy, 65, 4.5, (string) $line, ['size' => 8]);
                $cy += 4.5;
            }
        }

        $top = max($y + 16, $cy + 4);
        $pdf->textBox(self::LEFT, $top, 110, 6, $lead, ['size' => 9.5]);

        return $top + 8;
    }

    private function total(JapanesePdf $pdf, float $y, string $label, int $amount): float
    {
        $pdf->SetFillColor(230, 238, 245);
        $pdf->Rect(self::LEFT, $y, 100, 11, 'F');
        $pdf->textBox(self::LEFT + 2, $y, 40, 11, $label, ['size' => 10, 'bold' => true]);
        $pdf->textBox(self::LEFT + 40, $y, 58, 11, '¥'.number_format($amount).' -', ['size' => 15, 'bold' => true, 'align' => 'right']);

        return $y + 16;
    }

    /** @param  list<array{0: string, 1: int}>  $figures */
    private function statement(JapanesePdf $pdf, float $y, array $figures, ?string $due): float
    {
        $width = self::WIDTH / count($figures);
        foreach ($figures as $index => [$label, $amount]) {
            $x = self::LEFT + $index * $width;
            $last = $index === count($figures) - 1;
            $pdf->SetFillColor($last ? 5 : 240, $last ? 70 : 243, $last ? 126 : 247);
            $pdf->Rect($x, $y, $width, 6, 'F');
            $pdf->textBox($x, $y, $width, 6, $label, ['size' => 8, 'align' => 'center', 'color' => $last ? '#ffffff' : '#000000', 'border' => true]);
            $pdf->textBox($x, $y + 6, $width, 9, number_format($amount), ['size' => $last ? 11 : 9.5, 'bold' => $last, 'align' => 'right', 'border' => true]);
        }
        $y += 17;
        if ($due !== null) {
            $pdf->textBox(self::LEFT, $y, self::WIDTH, 6, 'お支払期限：'.$due, ['size' => 9.5, 'bold' => true]);
            $y += 8;
        }

        return $y;
    }

    /** @param  list<Model>  $rows */
    private function rows(JapanesePdf $pdf, float $y, array $rows): float
    {
        // 日付 | 注番 | 品名・摘要 | 数量 | 単位 | 単価 | 金額 | 税率
        $columns = [[18, '日付', 'center'], [22, '注番', 'left'], [62, '品名・摘要', 'left'], [18, '数量', 'right'], [10, '単位', 'center'], [18, '単価', 'right'], [22, '金額', 'right'], [10, '税率', 'center']];
        $x = self::LEFT;
        $pdf->SetFillColor(5, 70, 126);
        $pdf->Rect(self::LEFT, $y, self::WIDTH, 6.5, 'F');
        foreach ($columns as [$width, $label]) {
            $pdf->textBox($x, $y, $width, 6.5, $label, ['size' => 8, 'align' => 'center', 'color' => '#ffffff']);
            $x += $width;
        }
        $y += 6.5;

        foreach ($rows as $row) {
            $date = $row->getAttribute('line_date');
            $name = trim((string) $row->getAttribute('product_name').(filled($row->getAttribute('summary')) ? ' '.$row->getAttribute('summary') : ''));
            $cells = [
                $date instanceof \DateTimeInterface ? $date->format('m/d') : (filled($date) ? substr((string) $date, 5, 5) : ''),
                (string) $row->getAttribute('order_number'),
                $name,
                PortalData::number($row->getAttribute('quantity')),
                (string) $row->getAttribute('unit'),
                PortalData::number($row->getAttribute('unit_price')),
                number_format((int) $row->getAttribute('amount')),
                (string) $row->getAttribute('tax_rate'),
            ];
            $x = self::LEFT;
            foreach ($columns as $index => [$width, , $align]) {
                $pdf->textBox($x, $y, $width, 7, $cells[$index], ['size' => 8, 'align' => $align, 'border' => true]);
                $x += $width;
            }
            $y += 7;
        }

        return $y;
    }

    /**
     * @param  array<string, int>  $subtotals
     * @param  array<string, int>  $taxes
     */
    private function totals(JapanesePdf $pdf, float $y, array $subtotals, array $taxes, int $subtotal, int $tax): float
    {
        $x = self::LEFT + self::WIDTH - 80;
        $line = function (string $label, int $amount, bool $strong = false) use ($pdf, $x, &$y): void {
            $pdf->textBox($x, $y, 44, 6.5, $label, ['size' => 8.5, 'bold' => $strong, 'border' => true]);
            $pdf->textBox($x + 44, $y, 36, 6.5, '¥'.number_format($amount), ['size' => $strong ? 10 : 8.5, 'bold' => $strong, 'align' => 'right', 'border' => true]);
            $y += 6.5;
        };
        foreach ($subtotals as $rate => $amount) {
            if ($amount !== 0) {
                $line($rate.' 対象（税抜）', $amount);
                if (($taxes[$rate] ?? 0) !== 0) {
                    $line('　消費税（'.$rate.'）', $taxes[$rate]);
                }
            }
        }
        $line('小計（税抜）', $subtotal);
        $line('消費税', $tax);
        $line('合計（税込）', $subtotal + $tax, true);

        return $y;
    }
}
