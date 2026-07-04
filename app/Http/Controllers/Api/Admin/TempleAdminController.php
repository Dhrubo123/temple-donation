<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Donation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class TempleAdminController extends Controller
{
    /**
     * Helper to resolve the temple ID based on user role.
     * Super Admin must provide a temple_id query parameter.
     * Temple Admin is restricted to their own temple_id.
     */
    private function resolveTempleId(Request $request): int
    {
        $user = Auth::user();
        if ($user->role === 'super_admin') {
            $templeId = $request->query('temple_id');
            if (!$templeId) {
                throw new \InvalidArgumentException('The temple_id parameter is required for super admin access.');
            }
            return (int) $templeId;
        }
        return (int) $user->temple_id;
    }

    /**
     * Check if the authenticated user has a specific permission.
     * Super Admin bypasses all checks.
     */
    private function hasPermission(string $permission): bool
    {
        $user = Auth::user();
        if ($user->role === 'super_admin') {
            return true;
        }
        
        if ($user->permissions) {
            return isset($user->permissions[$permission]) && $user->permissions[$permission] === true;
        }

        return true; // default fallback
    }

    /**
     * Filtered Dashboard Cards for a specific Temple
     */
    public function getTempleOverview(Request $request)
    {
        try {
            $templeId = $this->resolveTempleId($request);
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 400);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'temple_total_collected' => Donation::where('temple_id', $templeId)->where('status', 'completed')->sum('amount'),
                'temple_total_donations_count' => Donation::where('temple_id', $templeId)->where('status', 'completed')->count(),
            ]
        ], 200);
    }

    /**
     * Filtered Money Collection History Table (Supports daily, weekly, monthly)
     */
    public function getTempleDonations(Request $request)
    {
        if (!$this->hasPermission('can_view_donations')) {
            return response()->json([
                'success' => false,
                'message' => 'Access Denied: You do not have permission to view donations.'
            ], 403);
        }

        try {
            $templeId = $this->resolveTempleId($request);
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 400);
        }

        $query = Donation::where('temple_id', $templeId);

        if ($request->has('timeframe')) {
            $timeframe = $request->query('timeframe');
            if ($timeframe === 'daily') {
                $query->whereDate('created_at', now()->toDateString());
            } elseif ($timeframe === 'weekly') {
                $query->whereBetween('created_at', [
                    now()->startOfWeek()->startOfDay(), 
                    now()->endOfWeek()->endOfDay()
                ]);
            } elseif ($timeframe === 'monthly') {
                $query->whereBetween('created_at', [
                    now()->startOfMonth()->startOfDay(), 
                    now()->endOfMonth()->endOfDay()
                ]);
            }
        }

        $donations = $query->latest()->get();

        return response()->json([
            'success' => true,
            'timeframe' => $request->query('timeframe', 'all'),
            'data' => $donations
        ], 200);
    }

    /**
     * Daily Wise report for donations (Supports daily, weekly, monthly)
     */
    public function getDonationReport(Request $request)
    {
        if (!$this->hasPermission('can_view_reports')) {
            return response()->json([
                'success' => false,
                'message' => 'Access Denied: You do not have permission to view reports.'
            ], 403);
        }

        try {
            $templeId = $this->resolveTempleId($request);
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 400);
        }

        $query = Donation::where('temple_id', $templeId)->where('status', 'completed');

        $timeframe = $request->query('timeframe', 'monthly'); // default to monthly report
        
        if ($timeframe === 'daily') {
            $query->whereDate('created_at', now()->toDateString());
        } elseif ($timeframe === 'weekly') {
            $query->whereBetween('created_at', [
                now()->startOfWeek()->startOfDay(), 
                now()->endOfWeek()->endOfDay()
            ]);
        } elseif ($timeframe === 'monthly') {
            $query->whereBetween('created_at', [
                now()->startOfMonth()->startOfDay(), 
                now()->endOfMonth()->endOfDay()
            ]);
        }

        // Group completed donations daily wise
        $report = $query->select(
            DB::raw('DATE(created_at) as date'),
            DB::raw('SUM(amount) as total_amount'),
            DB::raw('COUNT(*) as donation_count')
        )
        ->groupBy('date')
        ->orderBy('date', 'desc')
        ->get();

        return response()->json([
            'success' => true,
            'timeframe' => $timeframe,
            'data' => $report
        ], 200);
    }
}