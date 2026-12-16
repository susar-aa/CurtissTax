<?php

namespace App\Services;

use App\Models\Business;
use App\Models\TaxInvoice;
use Illuminate\Support\Facades\File;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

class TaxInvoicePdfService
{
    public function renderPdfBinary(TaxInvoice $invoice, Business $business): string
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

        // Gazette 2481/22 & Circular SEC/2026/E/03 prescribed date format: MM/DD/YYYY
        $dateFormat = 'm/d/Y';

        $previousLocale = app()->getLocale();
        app()->setLocale($locale);
        try {
            $html = view('invoices.pdf', [
                'invoice' => $invoice,
                'business' => $business,
                'dateFormat' => $dateFormat,
                'locale' => $locale,
                'fontFamily' => $locale === 'si'
                    ? 'abhayalibre, sfprodisplay, dejavusans, sans-serif'
                    : ($locale === 'ta' ? 'hindmadurai, sfprodisplay, dejavusans, sans-serif' : 'sfprodisplay, dejavusans, sans-serif'),
            ])->render();
        } finally {
            app()->setLocale($previousLocale);
        }

        $html = $this->applyMixedScriptOtlFonts($html, $customFontData);

        $docTitle = ($invoice->invoice_number ?: ('DRAFT-' . $invoice->id)) . ' - ' . __('app.tax_invoice_title');
        $mpdf->SetTitle($docTitle);
        $mpdf->WriteHTML($html);

        return (string) $mpdf->Output('', Destination::STRING_RETURN);
    }

    public function filename(TaxInvoice $invoice): string
    {
        $ref = $invoice->invoice_number ?: ('DRAFT-' . $invoice->id);
        $safe = preg_replace('/[^A-Za-z0-9_\-]/', '_', $ref);

        return "TaxInvoice_{$safe}.pdf";
    }

    /**
     * Wrap Sinhala (U+0D80-U+0DFF) and Tamil (U+0B80-U+0BFF) text runs inside HTML body
     * with OTL-enabled font spans so mixed-script invoices render with full shaping regardless of base locale.
     */
    private function applyMixedScriptOtlFonts(string $html, array $fontData): string
    {
        $parts = preg_split('/(<[^>]+>)/u', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false) {
            return $html;
        }

        $inBody = false;
        $sinhalaFont = isset($fontData['abhayalibre']) ? 'abhayalibre' : 'freeserif';
        $tamilFont = isset($fontData['hindmadurai']) ? 'hindmadurai' : 'freeserif';

        foreach ($parts as $i => $part) {
            if ($part === '') {
                continue;
            }
            if ($part[0] === '<') {
                if (stripos($part, '<body') === 0) {
                    $inBody = true;
                } elseif (stripos($part, '</body>') === 0) {
                    $inBody = false;
                }
                continue;
            }
            if (!$inBody) {
                continue;
            }

            $part = preg_replace('/([\x{0D80}-\x{0DFF}][\x{0D80}-\x{0DFF}\x{200C}\x{200D}\s]*[\x{0D80}-\x{0DFF}]|[\x{0D80}-\x{0DFF}])/u', '<span style="font-family: ' . $sinhalaFont . ';">$1</span>', $part);
            $part = preg_replace('/([\x{0B80}-\x{0BFF}][\x{0B80}-\x{0BFF}\s]*[\x{0B80}-\x{0BFF}]|[\x{0B80}-\x{0BFF}])/u', '<span style="font-family: ' . $tamilFont . ';">$1</span>', $part);
            $parts[$i] = $part;
        }

        return implode('', $parts);
    }
}
