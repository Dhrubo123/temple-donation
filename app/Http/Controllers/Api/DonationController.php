<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Donation;
use App\Models\Temple;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

class DonationController extends Controller
{
    /**
     * Submit a new donation transaction from mobile
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'temple_id'      => 'required|exists:temples,id',
            'payment_method' => 'required|string|in:bkash,nagad,bank',
            'amount'         => 'required|numeric|min:1',
            'transaction_id' => 'required_without:receipt_image|nullable|string|unique:donations,transaction_id',
            'receipt_image'  => 'nullable|image|mimes:jpeg,png,jpg,pdf|max:4096', // 4MB Max
            'donor_name'     => 'nullable|string|max:255',
        ], [
            'transaction_id.unique' => 'Security Error: This Transaction ID has already been used for another donation.',
            'transaction_id.required_without' => 'Please provide either a Transaction ID or upload a bank transfer receipt image.'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors'  => $validator->errors()
            ], 422);
        }

        $receiptImageUrl = null;
        if ($request->hasFile('receipt_image')) {
            $path = $request->file('receipt_image')->store('receipts', 'public');
            $receiptImageUrl = asset('storage/' . $path);
        }

        $user = Auth::user();

        $donation = Donation::create([
            'temple_id'         => $request->temple_id,
            'donor_id'          => $user->id,
            'amount'            => $request->amount,
            'status'            => 'pending', // Starts as pending until temple admin approves
            'donor_name'        => $request->donor_name ?? $user->name,
            'donor_email'       => $user->email,
            'payment_method'    => $request->payment_method,
            'transaction_id'    => $request->transaction_id,
            'receipt_image_url' => $receiptImageUrl,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Donation submitted successfully. Waiting for temple admin verification.',
            'data'    => $donation
        ], 201);
    }

    /**
     * Update donation status (Approve/Reject) from admin dashboard
     */
    public function updateStatus(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'status' => 'required|string|in:completed,failed',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors'  => $validator->errors()
            ], 422);
        }

        $user = Auth::user();

        // Retrieve the donation
        if ($user->role === 'super_admin') {
            $donation = Donation::findOrFail($id);
        } else {
            // Temple Admins can only approve donations belonging to their temple
            $donation = Donation::where('id', $id)
                ->where('temple_id', $user->temple_id)
                ->firstOrFail();
        }

        $donation->update([
            'status' => $request->status
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Donation status updated successfully.',
            'data'    => $donation
        ], 200);
    }
}
