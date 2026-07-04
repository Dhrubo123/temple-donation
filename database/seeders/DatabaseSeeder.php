<?php

namespace Database\Seeders;

use App\Models\Donation;
use App\Models\Temple;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // 1. Seed Super Admin
        User::create([
            'name' => 'Super Admin',
            'email' => 'superadmin@temple.com',
            'mobile' => '01900000000',
            'password' => Hash::make('password'),
            'role' => 'super_admin',
            'email_verified_at' => now(),
        ]);

        // 2. Seed Chattogram Buddha Bihar
        $chattogramTemple = Temple::create([
            'name' => 'Chattogram Buddha Bihar',
            'location' => 'Chattogram, Bangladesh',
            'bkash_number' => '01711111112',
            'nagad_number' => '01711111113',
            'bank_account' => '123-456-789-012 (DBBL)',
            'bkash_qr_code' => 'https://example.com/qr/chattogram_bkash.png',
            'nagad_qr_code' => 'https://example.com/qr/chattogram_nagad.png',
        ]);

        // Seed Admin for Chattogram
        User::create([
            'name' => 'Chattogram Admin',
            'email' => 'chattogram@temple.com',
            'mobile' => '01711111111',
            'password' => Hash::make('password'),
            'role' => 'temple_admin',
            'temple_id' => $chattogramTemple->id,
            'email_verified_at' => now(),
        ]);

        // Seed Donations for Chattogram Buddha Bihar (historical data)
        // Today
        Donation::factory()->count(3)->create([
            'temple_id' => $chattogramTemple->id,
            'created_at' => now(),
        ]);
        // This week (but not today)
        Donation::factory()->count(4)->create([
            'temple_id' => $chattogramTemple->id,
            'created_at' => now()->subDays(2),
        ]);
        // This month (but not this week)
        Donation::factory()->count(5)->create([
            'temple_id' => $chattogramTemple->id,
            'created_at' => now()->subDays(10),
        ]);
        // Older than this month
        Donation::factory()->count(3)->create([
            'temple_id' => $chattogramTemple->id,
            'created_at' => now()->subDays(35),
        ]);


        // 3. Seed Ramu Bihar
        $ramuTemple = Temple::create([
            'name' => 'Ramu Bihar',
            'location' => 'Ramu, Cox\'s Bazar, Bangladesh',
            'bkash_number' => '01822222223',
            'nagad_number' => '01822222224',
            'bank_account' => '987-654-321-098 (City Bank)',
            'bkash_qr_code' => 'https://example.com/qr/ramu_bkash.png',
            'nagad_qr_code' => 'https://example.com/qr/ramu_nagad.png',
        ]);

        // Seed Admin for Ramu
        User::create([
            'name' => 'Ramu Admin',
            'email' => 'ramu@temple.com',
            'mobile' => '01822222222',
            'password' => Hash::make('password'),
            'role' => 'temple_admin',
            'temple_id' => $ramuTemple->id,
            'email_verified_at' => now(),
        ]);

        // Seed Donations for Ramu Bihar (historical data)
        // Today
        Donation::factory()->count(2)->create([
            'temple_id' => $ramuTemple->id,
            'created_at' => now(),
        ]);
        // This week (but not today)
        Donation::factory()->count(3)->create([
            'temple_id' => $ramuTemple->id,
            'created_at' => now()->subDays(3),
        ]);
        // This month (but not this week)
        Donation::factory()->count(3)->create([
            'temple_id' => $ramuTemple->id,
            'created_at' => now()->subDays(15),
        ]);
        // Older than this month
        Donation::factory()->count(2)->create([
            'temple_id' => $ramuTemple->id,
            'created_at' => now()->subDays(40),
        ]);

        // 4. Seed News Articles
        \App\Models\News::create([
            'temple_id' => $chattogramTemple->id,
            'title'     => 'Kathina Chibar Dan Festival',
            'content'   => 'We are celebrating Kathina Chibar Dan on next full moon day. Everyone is cordially invited to participate.',
        ]);

        \App\Models\News::create([
            'temple_id' => $chattogramTemple->id,
            'title'     => 'Weekly Meditation Camp',
            'content'   => 'Join us for our weekly Vipassana meditation session every Friday at 6:00 PM.',
        ]);

        \App\Models\News::create([
            'temple_id' => $ramuTemple->id,
            'title'     => 'Ramu Pagoda Renovation Project',
            'content'   => 'The main pagoda renovation works have begun. We welcome any donations or voluntary help.',
        ]);

        // 5. Seed Social Timeline Posts
        $post1 = \App\Models\Post::create([
            'temple_id' => $chattogramTemple->id,
            'content'   => 'Today we successfully completed our midday Sanghadana. Many devotees joined and took part in the prayers.',
        ]);

        \App\Models\PostImage::create([
            'post_id' => $post1->id,
            'image_url' => 'https://images.unsplash.com/photo-1540555700478-4be289fbecef?auto=format&fit=crop&w=600&q=80',
        ]);
        \App\Models\PostImage::create([
            'post_id' => $post1->id,
            'image_url' => 'https://images.unsplash.com/photo-1609137144814-1e0e854b7327?auto=format&fit=crop&w=600&q=80',
        ]);

        $post2 = \App\Models\Post::create([
            'temple_id' => $ramuTemple->id,
            'content'   => 'Vipassana Meditation Camp starting at Ramu Bihar. Refresh your mind and find inner peace.',
        ]);

        \App\Models\PostImage::create([
            'post_id' => $post2->id,
            'image_url' => 'https://images.unsplash.com/photo-1506126613408-eca07ce68773?auto=format&fit=crop&w=600&q=80',
        ]);

        // Seed some comments and reactions
        $donor = \App\Models\User::create([
            'name' => 'John Donor',
            'email' => 'john@donor.com',
            'mobile' => '01933333333',
            'password' => Hash::make('password'),
            'role' => 'donor',
            'email_verified_at' => now(),
        ]);

        \App\Models\PostComment::create([
            'user_id' => $donor->id,
            'post_id' => $post1->id,
            'content' => 'Sadhu Sadhu Sadhu! Wonderful program.',
        ]);

        \App\Models\PostReaction::create([
            'user_id' => $donor->id,
            'post_id' => $post1->id,
            'type'    => 'love',
        ]);

        \App\Models\PostReaction::create([
            'user_id' => $donor->id,
            'post_id' => $post2->id,
            'type'    => 'like',
        ]);
    }
}
