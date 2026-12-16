<?php

declare(strict_types=1);

namespace Modules\PartnerPortal\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\PartnerPortal\Application\AccessLog;
use Modules\PartnerPortal\Application\DocumentPdf;
use Modules\PartnerPortal\Application\PartnerNotifier;
use Modules\PartnerPortal\Application\PortalData;
use Modules\PartnerPortal\Domain\PartnerNotificationKind;
use Modules\PartnerPortal\Http\Controllers\Concerns\ReadsPortalRequest;
use Modules\PartnerPortal\Models\PartnerAccessLog;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Downloads of the 取引先ポータル: the PDF of a published 納品書 / 請求書 (DocumentPdf) and the CSV of a list (UTF-8 with
 * BOM, opens in Excel) — each written to the access log, so the company sees that an invoice was received (PP-08).
 */
final class PortalDocumentController
{
    use ReadsPortalRequest;

    public function __construct(private readonly PortalData $data, private readonly DocumentPdf $pdf) {}

    public function deliveryNote(Request $request, int $note): Response
    {
        $partner = $this->customer($request);
        $record = $this->data->deliveryNote($partner, $note);
        $file = $this->pdf->deliveryNote($partner, $record);
        AccessLog::record($this->account($request), PartnerAccessLog::DOWNLOAD, $file['name']);
        PartnerNotifier::markDocumentRead($this->account($request), PartnerNotificationKind::DeliveryNote, $record->id);

        return self::pdf($file);
    }

    public function invoice(Request $request, int $invoice): Response
    {
        $partner = $this->customer($request, billing: true);
        $record = $this->data->invoice($partner, $invoice);
        $file = $this->pdf->invoice($partner, $record, $this->data->payment($partner, $record));
        AccessLog::record($this->account($request), PartnerAccessLog::DOWNLOAD, $file['name']);
        PartnerNotifier::markDocumentRead($this->account($request), PartnerNotificationKind::Invoice, $record->id);

        return self::pdf($file);
    }

    public function export(Request $request, string $list): StreamedResponse
    {
        $account = $this->account($request);
        $partner = match ($list) {
            'delivery-notes' => $this->customer($request),
            'invoices' => $this->customer($request, billing: true),
            'purchases' => $this->supplier($request),
            default => $this->supplier($request, billing: true),
        };
        $rows = $this->data->csvRows($partner, $list, $account->can_view_billing);
        $name = match ($list) {
            'delivery-notes' => '納品書',
            'invoices' => '請求書',
            'purchases' => '納品実績',
            default => '入金状況',
        }.'_'.now()->format('Ymd').'.csv';
        AccessLog::record($account, PartnerAccessLog::EXPORT, $name);

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'wb');
            if ($out === false) {
                return;
            }
            fwrite($out, "\xEF\xBB\xBF");
            foreach ($rows as $row) {
                fputcsv($out, array_map(self::cell(...), $row), ',', '"', '');
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    /** A cell that a spreadsheet would read as a formula gets a leading ' (CSV injection). */
    private static function cell(string $value): string
    {
        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) && ! is_numeric($value) ? "'".$value : $value;
    }

    /** @param  array{name: string, contents: string}  $file */
    private static function pdf(array $file): Response
    {
        $fallback = (string) preg_replace('/[^\x20-\x7E]|[%\/\\\\"]/', '_', $file['name']);

        return response($file['contents'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition('inline', $file['name'], $fallback),
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
