<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Branch;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index()
    {
        $business = app('current_business');
        $user = auth()->user();

        $canViewAudits = $user->hasPermission('audit.view', $business->id);

        $recentAudits = collect();
        if ($canViewAudits) {
            $recentAudits = AuditLog::where('business_id', $business->id)
                ->join('users', 'audit_logs.user_id', '=', 'users.id')
                ->select([
                    'audit_logs.id',
                    'audit_logs.event',
                    'audit_logs.auditable_type',
                    'audit_logs.created_at',
                    'users.name as user_name',
                ])
                ->orderBy('audit_logs.created_at', 'desc')
                ->limit(5)
                ->get();
        }

        $activeTeamCount = $business->memberships()->where('status', 'active')->count();
        $defaultBranch = Branch::where('business_id', $business->id)
            ->select(['id', 'name', 'is_main'])
            ->orderByDesc('is_main')
            ->first();

        $taxInvoiceMissingFields = [];
        if (trim((string) ($business->legal_name ?: $business->name)) === '') {
            $taxInvoiceMissingFields[] = 'Business legal / trading name';
        }
        if (trim((string) $business->address_line1) === '') {
            $taxInvoiceMissingFields[] = 'Registered Address (Address Line 1)';
        }
        $tin = trim((string) $business->tin);
        if ($tin === '' || !preg_match((string) config('vat.tin_regex', '/^\d{9}$/'), $tin)) {
            $taxInvoiceMissingFields[] = 'Valid 9-digit TIN';
        }
        if ($business->is_vat_registered) {
            $vatNo = trim((string) $business->vat_number);
            if ($vatNo === '' || !preg_match((string) config('vat.vat_number_regex', '/^[A-Za-z0-9\-]{6,30}$/'), $vatNo)) {
                $taxInvoiceMissingFields[] = 'Valid VAT Registration Number';
            }
            if (!$business->vat_registered_at) {
                $taxInvoiceMissingFields[] = 'VAT Registration Effective Date (required if issuing backdated invoices)';
            }
        }

        return view('app.dashboard', compact(
            'business',
            'recentAudits',
            'canViewAudits',
            'activeTeamCount',
            'defaultBranch',
            'taxInvoiceMissingFields'
        ));
    }
}
