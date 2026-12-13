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

        return view('app.dashboard', compact(
            'business',
            'recentAudits',
            'canViewAudits',
            'activeTeamCount',
            'defaultBranch'
        ));
    }
}
