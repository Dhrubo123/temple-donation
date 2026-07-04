<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Temple; // Ensure you have a Temple model generated
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class TempleManagementController extends Controller
{
    // 1. CREATE A NEW TEMPLE PROFILE
    public function storeTemple(Request $request)
    {
        $request->validate([
            'name'         => 'required|string|max:255',
            'location'     => 'required|string',
            'bkash_number' => 'nullable|string',
            'nagad_number' => 'nullable|string',
            'bank_account' => 'nullable|string',
            'bkash_qr'     => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
            'nagad_qr'     => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
        ]);

        $bkashQrPath = null;
        if ($request->hasFile('bkash_qr')) {
            $path = $request->file('bkash_qr')->store('qr_codes', 'public');
            $bkashQrPath = asset('storage/' . $path);
        }

        $nagadQrPath = null;
        if ($request->hasFile('nagad_qr')) {
            $path = $request->file('nagad_qr')->store('qr_codes', 'public');
            $nagadQrPath = asset('storage/' . $path);
        }

        $temple = Temple::create([
            'name'          => $request->name,
            'location'      => $request->location,
            'bkash_number'  => $request->bkash_number,
            'nagad_number'  => $request->nagad_number,
            'bank_account'  => $request->bank_account,
            'bkash_qr_code' => $bkashQrPath,
            'nagad_qr_code' => $nagadQrPath,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Temple registered successfully in system registry.',
            'temple'  => $temple
        ], 201);
    }

    // 2. CREATE AND ASSIGN A TEMPLE ADMIN MEMBER
    public function storeTempleAdmin(Request $request)
    {
        $request->validate([
            'name'        => 'required|string|max:255',
            'email'       => 'required|string|email|max:255|unique:users,email',
            'mobile'      => 'required|string|unique:users,mobile',
            'password'    => 'required|string|min:6|confirmed',
            'role'        => 'sometimes|string|in:temple_admin,super_admin',
            'temple_id'   => 'required_unless:role,super_admin|nullable|exists:temples,id',
            'permissions' => 'nullable|array',
        ]);

        $role = $request->role ?? 'temple_admin';

        // Default permissions if not provided
        $permissions = $request->permissions ?? [
            'can_view_donations'      => true,
            'can_view_reports'        => true,
            'can_edit_temple'          => false,
            'can_manage_news'         => true,
            'can_manage_posts'        => true,
            'can_send_notifications'  => true,
        ];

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
            'message' => $role === 'super_admin' ? 'Super Admin account provisioned successfully!' : 'Temple Admin member account provisioned successfully!',
            'user'    => $admin
        ], 201);
    }

    // 3. GET DYNAMIC LIST OF ALL TEMPLES (For mobile dropdown)
    public function getAllTemples()
    {
        $temples = Temple::all(['id', 'name', 'location', 'bkash_number', 'nagad_number', 'bank_account', 'bkash_qr_code', 'nagad_qr_code']);
        return response()->json([
            'success' => true,
            'data'    => $temples
        ], 200);
    }
}