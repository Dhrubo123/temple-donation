<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class FirebaseService
{
    /**
     * Send push notification to a list of device tokens.
     */
    public function sendPushNotification(array $deviceTokens, string $title, string $body, array $data = [], ?string $imageUrl = null)
    {
        if (empty($deviceTokens)) {
            Log::info("FCM: No device tokens to send push notification.");
            return false;
        }

        $serviceAccountPath = storage_path('app/firebase-service-account.json');

        if (!file_exists($serviceAccountPath)) {
            Log::warning("FCM: firebase-service-account.json not found in storage/app/. Skipping real-time push notification.");
            Log::info("FCM broadcast payload: Title: {$title}, Body: {$body}, Image: {$imageUrl}, Tokens count: " . count($deviceTokens));
            return false;
        }

        try {
            $serviceAccount = json_decode(file_get_contents($serviceAccountPath), true);
            $projectId = $serviceAccount['project_id'];

            // Fetch Access Token using JWT
            $accessToken = $this->getGoogleAccessToken($serviceAccount);
            if (!$accessToken) {
                Log::error("FCM: Failed to generate OAuth2 access token for Google API.");
                return false;
            }

            // In FCM HTTP v1, we send notifications individually
            foreach ($deviceTokens as $token) {
                $notificationPayload = [
                    'title' => $title,
                    'body'  => $body,
                ];

                if ($imageUrl) {
                    $notificationPayload['image'] = $imageUrl;
                }

                $response = Http::withHeaders([
                    'Authorization' => 'Bearer ' . $accessToken,
                    'Content-Type'  => 'application/json',
                ])->post("https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send", [
                    'message' => [
                        'token' => $token,
                        'notification' => $notificationPayload,
                        'data' => array_map('strval', $data), // ensure all values are string
                    ]
                ]);

                if ($response->failed()) {
                    Log::error("FCM: Failed to send push to token {$token}. Error: " . $response->body());
                } else {
                    Log::info("FCM: Push notification sent successfully to token {$token}");
                }
            }

            return true;
        } catch (\Exception $e) {
            Log::error("FCM Exception: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Generate OAuth2 Access Token using JWT assertion (RS256 Private Key signing)
     */
    private function getGoogleAccessToken(array $serviceAccount): ?string
    {
        $header = json_encode(['alg' => 'RS256', 'typ' => 'JWT']);
        
        $now = time();
        $payload = json_encode([
            'iss'   => $serviceAccount['client_email'],
            'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
            'aud'   => 'https://oauth2.googleapis.com/token',
            'exp'   => $now + 3600,
            'iat'   => $now
        ]);

        $base64UrlHeader = $this->base64UrlEncode($header);
        $base64UrlPayload = $this->base64UrlEncode($payload);

        $signatureInput = $base64UrlHeader . "." . $base64UrlPayload;
        $privateKey = $serviceAccount['private_key'];

        $signature = '';
        if (!openssl_sign($signatureInput, $signature, $privateKey, 'SHA256')) {
            return null;
        }

        $base64UrlSignature = $this->base64UrlEncode($signature);
        $jwt = $signatureInput . "." . $base64UrlSignature;

        $response = Http::asForm()->post('https://oauth2.googleapis.com/token', [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion'  => $jwt,
        ]);

        if ($response->failed()) {
            Log::error("Google OAuth Token fetch failed: " . $response->body());
            return null;
        }

        return $response->json('access_token');
    }

    private function base64UrlEncode(string $data): string
    {
        return str_replace(['+', '/', '='], ['-', '_', ''], base64_encode($data));
    }
}
