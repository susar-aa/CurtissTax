<?php

namespace App\Services;

use App\Models\Business;
use App\Models\CommercialInvoice;
use Illuminate\Support\Facades\File;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

class CommercialInvoicePdfService
{
    public function renderPdfBinary(CommercialInvoice $invoice, Business $business): string
    {
        $invoice->loadMissing(['items', 'customer']);
        $business->loadMissing('settings');

        $fontDir = (string) config('pdf.font_dir', storage_path('fonts'));
        $fontCache = (string) config('pdf.font_cache', storage_path('fonts/cache'));
        File::ensureDirectoryExists($fontDir);
        File::ensureDirectoryExists($fontCache);

        $defaultConfig = (new ConfigVariables())->getDefaults();
        $fontDirs = $defaultConfig['fontDir'];

        $defaultFontConfig = (new FontVariables())->getDefaults();
        $fontData = $defaultFontConfig['fontdata'];

        $customFontDirs = array_merge($fontDirs, [$fontDir]);
        $customFontData = $fontData;

        if (is_file($fontDir . DIRECTORY_SEPARATOR . 'AbhayaLibre-Regular.ttf')) {
            $customFontData['abhayalibre'] = [
                'R' => 'AbhayaLibre-Regular.ttf',
                'B' => is_file($fontDir . DIRECTORY_SEPARATOR . 'AbhayaLibre-Bold.ttf')
                    ? 'AbhayaLibre-Bold.ttf'
                    : 'AbhayaLibre-Regular.ttf',
                'useOTL' => 0xFF,
            ];
        }

        if (is_file($fontDir . DIRECTORY_SEPARATOR . 'HindMadurai-Regular.ttf')) {
            $customFontData['hindmadurai'] = [
                'R' => 'HindMadurai-Regular.ttf',
                'B' => is_file($fontDir . DIRECTORY_SEPARATOR . 'HindMadurai-Bold.ttf')
                    ? 'HindMadurai-Bold.ttf'
                    : 'HindMadurai-Regular.ttf',
                'useOTL' => 0xFF,
            ];
        }

        if (is_file($fontDir . DIRECTORY_SEPARATOR . 'sf_pro_display_regular.ttf')) {
            $customFontData['sfprodisplay'] = [
                'R' => 'sf_pro_display_regular.ttf',
                'B' => is_file($fontDir . DIRECTORY_SEPARATOR . 'sf_pro_display_bold.ttf')
                    ? 'sf_pro_display_bold.ttf'
                    : 'sf_pro_display_regular.ttf',
            ];
        }

        $locale = in_array($invoice->invoice_locale, ['en', 'si', 'ta'], true) ? $invoice->invoice_locale : 'en';
        $defaultFont = match ($locale) {
            'si' => isset($customFontData['abhayalibre']) ? 'abhayalibre' : 'freeserif',
            'ta' => isset($customFontData['hindmadurai']) ? 'hindmadurai' : 'freeserif',
            default => isset($customFontData['sfprodisplay']) ? 'sfprodisplay' : 'dejavusans',
        };

        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4',
            'orientation' => 'P',
            'margin_left' => 14,
            'margin_right' => 14,
            'margin_top' => 14,
            'margin_bottom' => 16,
            'tempDir' => $fontCache,
            'fontDir' => $customFontDirs,
            'fontdata' => $customFontData,
            'default_font' => $defaultFont,
            'autoScriptToLang' => false,
            'autoLangToFont' => false,
            'useSubstitutions' => true,
            'backupSubsFont' => ['dejavusans', 'freeserif'],
        ]);

        $dateFormat = $business->settings?->date_format ?: 'Y-m-d';

        $previousLocale = app()->getLocale();
        app()->setLocale($locale);
        try {
            $html = view('commercial-invoices.pdf', [
                'invoice' => $invoice,
                'business' => $business,
                'dateFormat' => $dateFormat,
                'locale' => $locale,
                'fontFamily' => $locale === 'si'
                    ? 'abhayalibre, sfprodisplay, dejavusans'
                    : ($locale === 'ta' ? 'hindmadurai, sfprodisplay, dejavusans' : 'sfprodisplay, dejavusans'),
            ])->render();
        } finally {
            app()->setLocale($previousLocale);
        }

        $mpdf->SetTitle('COMMERCIAL INVOICE ' . ($invoice->invoice_number ?? 'DRAFT'));
        $mpdf->WriteHTML($html);

        return $mpdf->Output('', Destination::STRING_RETURN);
    }
}
