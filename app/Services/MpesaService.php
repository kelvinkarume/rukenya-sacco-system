<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Exception;
use InvalidArgumentException;

class MpesaService
{
    /**
     * Initiate an M-Pesa STK Push (Lipa Na M-Pesa Online) Request.
     *
     * @param float|int $amount The money amount to charge.
     * @param string $phone The formatted phone number (e.g., 2547XXXXXXXX).
     * @return array
     * @throws Exception
     */
    public function stkPush($amount, $phone, $accountReference = 'RukenyaSACCO', $transactionDescription = 'Savings Deposit Push')
    {
        $baseUrl = $this->baseUrl();
        $endpoint = $baseUrl . '/mpesa/stkpush/v1/processrequest';

        $shortcode = config('services.mpesa.shortcode');
        $passkey = config('services.mpesa.passkey');
        if (!$shortcode || !$passkey) {
            throw new InvalidArgumentException('M-Pesa STK shortcode and passkey must be configured.');
        }

        $phone = $this->normalizePhone($phone);
        $accessToken = $this->generateAccessToken($baseUrl);

        if (!$accessToken) {
            throw new Exception("Failed to generate M-Pesa access token. Check API Credentials.");
        }

        $timestamp = now()->format('YmdHis');
        $password = base64_encode($shortcode . $passkey . $timestamp);

        $response = Http::withToken($accessToken)
            ->timeout(20)
            ->withHeaders([
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ])
            ->post($endpoint, [
                'BusinessShortCode' => $shortcode,
                'Password' => $password,
                'Timestamp' => $timestamp,
                'TransactionType' => 'CustomerPayBillOnline',
                'Amount' => round($amount),
                'PartyA' => $phone,
                'PartyB' => $shortcode,
                'PhoneNumber' => $phone,
                'CallBackURL' => $this->callbackUrl(config('services.mpesa.callback')),
                'AccountReference' => $accountReference,
                'TransactionDesc' => $transactionDescription,
            ]);

        if ($response->failed()) {
            Log::error('M-Pesa STK Gateway Network Error Gateway: ', [
                'status' => $response->status(),
            ]);
            throw new Exception("M-Pesa Gateway communication failed with status code: " . $response->status());
        }

        return $response->json() ?? [];
    }


    public function b2cDisburse($phone, $amount, $remarks = "Withdrawal")
{
    $baseUrl = $this->baseUrl();
        
    $url = $baseUrl . '/mpesa/b2c/v1/paymentrequest';

    foreach (['b2c_shortcode', 'b2c_initiator', 'b2c_security_credential', 'b2c_result_callback', 'b2c_timeout_callback'] as $requiredConfig) {
        if (!config('services.mpesa.' . $requiredConfig)) {
            throw new InvalidArgumentException('M-Pesa B2C configuration is incomplete.');
        }
    }

    $token = $this->generateAccessToken($baseUrl);

    if (!$token) {
        Log::error('B2C Authorization Failed: Unable to fetch valid token.');
        return ['ResponseCode' => '1', 'ResponseDescription' => 'Internal Authorization Token Failure'];
    }

    // Normalize Kenyan mobile numbers to the 2547... / 2541... Daraja format.
    $formattedPhone = $this->normalizePhone($phone);

    $payload = [
        'InitiatorName' => config('services.mpesa.b2c_initiator'),
        'SecurityCredential' => config('services.mpesa.b2c_security_credential'),
        'CommandID' => 'BusinessPayment', // Options: 'SalaryPayment', 'BusinessPayment'
        'Amount' => round($amount),
        'PartyA' => config('services.mpesa.b2c_shortcode'),
        'PartyB' => $formattedPhone,
        'Remarks' => $remarks,
        'QueueTimeOutURL' => $this->callbackUrl(config('services.mpesa.b2c_timeout_callback')),
        'ResultURL' => $this->callbackUrl(config('services.mpesa.b2c_result_callback')),
        'Occasion' => 'Savings Withdrawal'
    ];

    $response = Http::withToken($token)
        ->timeout(20)
        ->withHeaders([
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ])
        ->post($url, $payload);
        
    if ($response->failed()) {
        Log::error('M-Pesa B2C gateway request failed.', [
            'status' => $response->status(),
            'body' => $response->body(),
        ]);

        throw new Exception('M-Pesa B2C gateway communication failed.');
    }

    return $response->json() ?? [];
}
    /**
     * Generate access token from Safaricom OAuth Gateway
     *
     * @param string $baseUrl
     * @return string|null
     */
    private function generateAccessToken($baseUrl)
    {
        $endpoint = $baseUrl . '/oauth/v1/generate?grant_type=client_credentials';
        
        $consumerKey = config('services.mpesa.key');
        $consumerSecret = config('services.mpesa.secret');
        if (!$consumerKey || !$consumerSecret) {
            throw new InvalidArgumentException('M-Pesa consumer credentials must be configured.');
        }

        $response = Http::timeout(15)->withBasicAuth($consumerKey, $consumerSecret)
            ->withHeaders([
                'Accept' => 'application/json',
            ])
            ->get($endpoint);

        if ($response->successful()) {
            return $response->json()['access_token'] ?? null;
        }

        Log::error('M-Pesa OAuth Authentication Failed: ', [
            'status' => $response->status(),
            'body' => $response->body()
        ]);

        return null;
    }

    private function baseUrl(): string
    {
        return match (config('services.mpesa.env')) {
            'sandbox' => 'https://sandbox.safaricom.co.ke',
            'production' => 'https://api.safaricom.co.ke',
            default => throw new InvalidArgumentException('MPESA_ENV must be sandbox or production.'),
        };
    }

    private function normalizePhone(string $phone): string
    {
        $phone = preg_replace('/[\s()+-]/', '', $phone);
        if (preg_match('/^0[17]\d{8}$/', $phone)) {
            $phone = '254' . substr($phone, 1);
        }

        if (!preg_match('/^254[17]\d{8}$/', $phone)) {
            throw new InvalidArgumentException('Invalid Kenyan M-Pesa phone number.');
        }

        return $phone;
    }

    private function callbackUrl(string $url): string
    {
        $token = config('services.mpesa.callback_token');
        if (!$token) {
            return $url;
        }

        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        if (isset($query['token'])) {
            if (!hash_equals((string) $token, (string) $query['token'])) {
                throw new InvalidArgumentException('M-Pesa callback URL contains a different callback token.');
            }

            return $url;
        }

        return $url . (str_contains($url, '?') ? '&' : '?') . 'token=' . rawurlencode((string) $token);
    }
}
