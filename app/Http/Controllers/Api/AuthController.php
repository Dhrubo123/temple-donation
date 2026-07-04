<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Auth;
use App\Mail\SendOtpMail;

class AuthController extends Controller
{
    /**
     * 1. Registration API (For Flutter Mobile Apps)
     */
    public function register(Request $request)
    {
        // Validate inputs coming from Flutter
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users,email',
            'mobile' => 'required|string|max:20|unique:users,mobile',
            'password' => 'required|string|min:6|confirmed', // expects password_confirmation
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors' => $validator->errors()
            ], 422);
        }

        // Create the user profile inside the 'users' table
        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'mobile' => $request->mobile,
            'password' => Hash::make($request->password),
            'role' => 'donor', // Default signup role for mobile users
            'temple_id' => null,
        ]);

        // Generate a 6-digit random OTP
        $otp = rand(100000, 999999);

        // Save the OTP in the server Cache for 15 minutes mapped to their email string
        Cache::put('otp_' . $user->email, $otp, now()->addMinutes(15));

        // Dispatch the automated mail containing the OTP
        Mail::to($user->email)->send(new SendOtpMail($otp));

        return response()->json([
            'success' => true,
            'message' => 'Account created successfully! An OTP verification code has been sent to your Gmail.',
            'email' => $user->email
        ], 201);
    }

    /**
     * 2. OTP Verification API
     */
    public function verifyOtp(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email|exists:users,email',
            'otp' => 'required|numeric|digits:6',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors' => $validator->errors()
            ], 422);
        }

        // Get the saved OTP from server cache
        $cachedOtp = Cache::get('otp_' . $request->email);

        if (!$cachedOtp || $cachedOtp != $request->otp) {
            return response()->json([
                'success' => false,
                'message' => 'The verification code is invalid or has expired.'
            ], 400);
        }

        // Mark user as active by adding the current timestamp
        $user = User::where('email', $request->email)->first();
        $user->email_verified_at = now();
        $user->save();

        // Remove OTP from cache so it cannot be reused
        Cache::forget('otp_' . $request->email);

        // Issue their login authorization token
        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'success' => true,
            'message' => 'Email verified successfully. Welcome inside!',
            'token' => $token,
            'user' => $user
        ], 200);
    }

    /**
     * 3. Login API (Supports Mobile + Password for Flutter & Email + Password for React)
     */
    public function login(Request $request)
    {
        // Conditionally require either mobile OR email, plus the password field
        $validator = Validator::make($request->all(), [
            'email'    => 'required_without:mobile|nullable|email',
            'mobile'   => 'required_without:email|nullable|string',
            'password' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors' => $validator->errors()
            ], 422);
        }

        // Query user dynamically based on whichever field they provided
        if ($request->has('email') && !is_null($request->email)) {
            $user = User::where('email', $request->email)->first();
        } else {
            $user = User::where('mobile', $request->mobile)->first();
        }

        // Check if user exists and verify password hash match matches
        if (!$user || !Hash::check($request->password, $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid login credentials.'
            ], 401);
        }

        // Restrict login access if the email verification step was skipped/incomplete
        if (is_null($user->email_verified_at)) {
            return response()->json([
                'success' => false,
                'message' => 'Your email verification process is incomplete.',
                'email' => $user->email
            ], 403);
        }

        // Valid setup -> Generate and respond with Auth Token
        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'success' => true,
            'message' => 'Authenticated successfully.',
            'token' => $token,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'mobile' => $user->mobile,
                'role' => $user->role,
                'temple_id' => $user->temple_id
            ]
        ], 200);
    }
}