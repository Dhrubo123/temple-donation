<?php

namespace Tests\Feature;

use App\Models\Donation;
use App\Models\Temple;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DonorDonationTest extends TestCase
{
    use RefreshDatabase;

    private User $chattogramAdmin;
    private User $ramuAdmin;
    private User $donor;
    private Temple $chattogramTemple;
    private Temple $ramuTemple;

    protected function setUp(): void
    {
        parent::setUp();

        // Create Temples with payment details
        $this->chattogramTemple = Temple::create([
            'name'          => 'Chattogram Buddha Bihar',
            'location'      => 'Chattogram, Bangladesh',
            'bkash_number'  => '01711111112',
            'nagad_number'  => '01711111113',
            'bank_account'  => '123-456-789-012',
            'bkash_qr_code' => 'http://localhost/storage/qr/chattogram_bkash.png',
        ]);

        $this->ramuTemple = Temple::create([
            'name'          => 'Ramu Bihar',
            'location'      => 'Ramu, Cox\'s Bazar',
            'bkash_number'  => '01822222223',
            'nagad_number'  => '01822222224',
        ]);

        // Create Temple Admins
        $this->chattogramAdmin = User::factory()->create([
            'email'     => 'chattogram@temple.com',
            'role'      => 'temple_admin',
            'temple_id' => $this->chattogramTemple->id,
        ]);

        $this->ramuAdmin = User::factory()->create([
            'email'     => 'ramu@temple.com',
            'role'      => 'temple_admin',
            'temple_id' => $this->ramuTemple->id,
        ]);

        // Create Donor
        $this->donor = User::factory()->create([
            'role' => 'donor',
        ]);
    }

    /**
     * Test dynamic temple dropdown lists details correctly.
     */
    public function test_public_user_can_fetch_temples_list_with_payment_credentials()
    {
        $response = $this->getJson('/api/temples');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'data' => [
                    '*' => [
                        'id', 'name', 'location', 'bkash_number', 'nagad_number',
                        'bank_account', 'bkash_qr_code', 'nagad_qr_code'
                    ]
                ]
            ]);

        $data = $response->json('data');
        $this->assertCount(2, $data);
        $this->assertEquals('01711111112', $data[0]['bkash_number']);
        $this->assertEquals('http://localhost/storage/qr/chattogram_bkash.png', $data[0]['bkash_qr_code']);
    }

    /**
     * Test donor can submit a donation from mobile and it goes as pending.
     */
    public function test_donor_can_submit_donation_transaction()
    {
        $response = $this->actingAs($this->donor)
            ->postJson('/api/donations', [
                'temple_id'      => $this->chattogramTemple->id,
                'payment_method' => 'bkash',
                'amount'         => 500.00,
                'transaction_id' => 'TRX_UNIQUE_100',
                'donor_name'     => 'Custom Donor Name',
            ]);

        $response->assertStatus(201)
            ->assertJson([
                'success' => true,
                'message' => 'Donation submitted successfully. Waiting for temple admin verification.'
            ]);

        $this->assertDatabaseHas('donations', [
            'temple_id'      => $this->chattogramTemple->id,
            'donor_id'       => $this->donor->id,
            'amount'         => 500.00,
            'status'         => 'pending',
            'transaction_id' => 'TRX_UNIQUE_100',
            'donor_name'     => 'Custom Donor Name',
        ]);
    }

    /**
     * Test double spending security: cannot submit identical transaction ID.
     */
    public function test_duplicate_transaction_id_is_blocked()
    {
        // 1. Submit first donation
        $this->actingAs($this->donor)
            ->postJson('/api/donations', [
                'temple_id'      => $this->chattogramTemple->id,
                'payment_method' => 'bkash',
                'amount'         => 500.00,
                'transaction_id' => 'TRX_DUPLICATE_CHECK',
            ])->assertStatus(201);

        // 2. Submit second donation with same transaction ID -> Should fail validation
        $response = $this->actingAs($this->donor)
            ->postJson('/api/donations', [
                'temple_id'      => $this->ramuTemple->id,
                'payment_method' => 'nagad',
                'amount'         => 1000.00,
                'transaction_id' => 'TRX_DUPLICATE_CHECK',
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors('transaction_id');
    }

    /**
     * Test temple admin can approve pending donation.
     */
    public function test_temple_admin_can_approve_donation()
    {
        $donation = Donation::create([
            'temple_id'      => $this->chattogramTemple->id,
            'donor_id'       => $this->donor->id,
            'amount'         => 250.00,
            'status'         => 'pending',
            'transaction_id' => 'TRX_PENDING_ADMIN_CHECK',
        ]);

        $response = $this->actingAs($this->chattogramAdmin)
            ->putJson("/api/temple-admin/donations/{$donation->id}/status", [
                'status' => 'completed',
            ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Donation status updated successfully.'
            ]);

        $donation->refresh();
        $this->assertEquals('completed', $donation->status);
    }

    /**
     * Test temple admin cannot update status of a donation belonging to another temple.
     */
    public function test_temple_admin_restricted_from_other_temple_donation_approval()
    {
        $donation = Donation::create([
            'temple_id'      => $this->ramuTemple->id,
            'donor_id'       => $this->donor->id,
            'amount'         => 300.00,
            'status'         => 'pending',
            'transaction_id' => 'TRX_OTHER_TEMPLE',
        ]);

        $response = $this->actingAs($this->chattogramAdmin)
            ->putJson("/api/temple-admin/donations/{$donation->id}/status", [
                'status' => 'completed',
            ]);

        $response->assertStatus(404);
    }

    /**
     * Test bank transfer donation submission with receipt image upload.
     */
    public function test_donor_can_submit_bank_donation_with_receipt_upload()
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        $file = \Illuminate\Http\UploadedFile::fake()->image('receipt.jpg');

        $response = $this->actingAs($this->donor)
            ->postJson('/api/donations', [
                'temple_id'      => $this->chattogramTemple->id,
                'payment_method' => 'bank',
                'amount'         => 1500.00,
                'receipt_image'  => $file,
            ]);

        $response->assertStatus(201)
            ->assertJson([
                'success' => true,
                'message' => 'Donation submitted successfully. Waiting for temple admin verification.'
            ]);

        $donation = Donation::where('amount', 1500.00)->first();
        $this->assertNotNull($donation->receipt_image_url);
        
        $filename = basename($donation->receipt_image_url);
        \Illuminate\Support\Facades\Storage::disk('public')->assertExists('receipts/' . $filename);
    }

    /**
     * Test bank transfer donation fails if both transaction_id and receipt_image are missing.
     */
    public function test_donation_fails_if_both_trix_and_receipt_are_missing()
    {
        $response = $this->actingAs($this->donor)
            ->postJson('/api/donations', [
                'temple_id'      => $this->chattogramTemple->id,
                'payment_method' => 'bank',
                'amount'         => 1500.00,
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors('transaction_id');
    }
}
