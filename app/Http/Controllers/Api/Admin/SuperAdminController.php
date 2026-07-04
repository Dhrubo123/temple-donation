<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Temple;
use App\Models\User;
use App\Models\Donation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class SuperAdminController extends Controller
{
    /**
     * Super Admin Master Statistics
     */
    public function getGlobalOverview()
    {
        // Find highest single completed donation
        $highestDonation = Donation::where('status', 'completed')
            ->with('temple')
            ->orderBy('amount', 'desc')
            ->first();

        // Find temple with highest total collections
        $highestTempleCollection = Temple::leftJoin('donations', function($join) {
                $join->on('temples.id', '=', 'donations.temple_id')
                     ->where('donations.status', '=', 'completed');
            })
            ->select('temples.id', 'temples.name')
            ->selectRaw('COALESCE(SUM(donations.amount), 0) as total_collected')
            ->groupBy('temples.id', 'temples.name')
            ->orderBy('total_collected', 'desc')
            ->first();

        return response()->json([
            'success' => true,
            'data' => [
                'total_temples' => Temple::count(),
                'total_registered_donors' => User::where('role', 'donor')->count(),
                'total_global_collections' => Donation::where('status', 'completed')->sum('amount'),
                'highest_single_donation' => $highestDonation ? [
                    'amount' => $highestDonation->amount,
                    'donor_name' => $highestDonation->donor_name,
                    'temple_name' => $highestDonation->temple ? $highestDonation->temple->name : 'N/A'
                ] : null,
                'temple_with_highest_collection' => $highestTempleCollection ? [
                    'temple_id' => $highestTempleCollection->id,
                    'name' => $highestTempleCollection->name,
                    'total_collected' => $highestTempleCollection->total_collected,
                ] : null
            ]
        ], 200);
    }

    /**
     * Master list of all temples for your central dashboard table (ranked by donations desc)
     */
    public function getAllTemplesList()
    {
        $temples = Temple::leftJoin('donations', function($join) {
                $join->on('temples.id', '=', 'donations.temple_id')
                     ->where('donations.status', '=', 'completed');
            })
            ->select('temples.*')
            ->selectRaw('COALESCE(SUM(donations.amount), 0) as total_donations')
            ->selectRaw('COUNT(DISTINCT donations.id) as donations_count')
            ->withCount('users')
            ->groupBy('temples.id')
            ->orderBy('total_donations', 'desc')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $temples
        ], 200);
    }

    /**
     * Create a new local Temple/Vihara Admin
     */
    public function createTempleAdmin(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name'        => 'required|string|max:255',
            'email'       => 'required|string|email|max:255|unique:users,email',
            'mobile'      => 'nullable|string|max:20|unique:users,mobile',
            'password'    => 'required|string|min:6',
            'role'        => 'sometimes|string|in:temple_admin,super_admin',
            'temple_id'   => 'required_unless:role,super_admin|nullable|exists:temples,id',
            'permissions' => 'nullable|array',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors'  => $validator->errors()
            ], 422);
        }

        $role = $request->role ?? 'temple_admin';

        // Set default permissions if not provided
        $permissions = $request->permissions ?? [
            'can_view_donations'      => true,
            'can_view_reports'        => true,
            'can_edit_temple'          => false,
            'can_manage_news'         => true,
            'can_manage_posts'        => true,
            'can_send_notifications'  => true,
        ];

        // Super admins have all permissions by default
        if ($role === 'super_admin') {
            $permissions = [
                'can_view_donations'      => true,
                'can_view_reports'        => true,
                'can_edit_temple'          => true,
                'can_manage_news'         => true,
                'can_manage_posts'        => true,
                'can_send_notifications'  => true,
            ];
        }

        $admin = User::create([
            'name'              => $request->name,
            'email'             => $request->email,
            'mobile'            => $request->mobile,
            'password'          => Hash::make($request->password),
            'role'              => $role, 
            'temple_id'         => $role === 'super_admin' ? null : $request->temple_id, 
            'permissions'       => $permissions,
            'email_verified_at' => now(), // Auto-verify so they don't need OTP step to log in
        ]);

        return response()->json([
            'success' => true,
            'message' => $role === 'super_admin' ? 'Super Admin created successfully.' : 'Temple Admin created successfully.',
            'data'    => $admin
        ], 201);
    }

    /**
     * Update an existing Temple/Vihara Admin (email, password, permissions)
     */
    public function updateTempleAdmin(Request $request, $id)
    {
        $admin = User::where('role', 'temple_admin')->findOrFail($id);

        $validator = Validator::make($request->all(), [
            'name'        => 'sometimes|required|string|max:255',
            'email'       => 'sometimes|required|string|email|max:255|unique:users,email,' . $id,
            'mobile'      => 'sometimes|nullable|string|max:20|unique:users,mobile,' . $id,
            'password'    => 'sometimes|nullable|string|min:6',
            'temple_id'   => 'sometimes|required|exists:temples,id',
            'permissions' => 'sometimes|nullable|array',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors'  => $validator->errors()
            ], 422);
        }

        $data = $request->only(['name', 'email', 'mobile', 'temple_id', 'permissions']);

        if ($request->filled('password')) {
            $data['password'] = Hash::make($request->password);
        }

        $admin->update($data);

        return response()->json([
            'success' => true,
            'message' => 'Temple Admin updated successfully.',
            'data'    => $admin
        ], 200);
    }
}