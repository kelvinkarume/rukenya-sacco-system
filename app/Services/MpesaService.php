<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Exception;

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
    public function stkPush($amount, $phone)
    {
        // 1. Determine target endpoints based on environment
        $isSandbox = config('services.mpesa.env') === 'sandbox';
        $baseUrl = $isSandbox 
            ? 'https://sandbox.safaricom.co.ke' 
            : 'https://api.safaricom.co.ke';
            
        $endpoint = $baseUrl . '/mpesa/stkpush/v1/processrequest';

        // 2. Fetch valid OAuth bearer token
        $accessToken = $this->generateAccessToken($baseUrl);

        if (!$accessToken) {
            throw new Exception("Failed to generate M-Pesa access token. Check API Credentials.");
        }

        // 3. Prepare parameters for security hash
        $timestamp = now()->format('YmdHis');
        $shortcode = config('services.mpesa.shortcode');
        $passkey = config('services.mpesa.passkey');
        
        // Password hash formula: Base64_Encode(Shortcode + Passkey + Timestamp)
        $password = base64_encode($shortcode . $passkey . $timestamp);

        // 4. Dispatch the HTTP POST request to Daraja
        $response = Http::withToken($accessToken)
            ->withHeaders([
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ])
            ->post($endpoint, [
                'BusinessShortCode' => $shortcode,
                'Password' => $password,
                'Timestamp' => $timestamp,
                'TransactionType' => 'CustomerPayBillOnline', // Alternative: 'CustomerBuyGoodsOnline'
                'Amount' => round($amount),
                'PartyA' => $phone,
                'PartyB' => $shortcode,
                'PhoneNumber' => $phone,
                'CallBackURL' => config('services.mpesa.callback'),
                'AccountReference' => 'RukenyaSACCO',
                'TransactionDesc' => 'Savings Deposit Push',
            ]);

        // 5. Check structural exceptions before passing array back to controller
        if ($response->failed()) {
            Log::error('M-Pesa STK Gateway Network Error Gateway: ', [
                'status' => $response->status(),
                'body' => $response->body()
            ]);
            throw new Exception("M-Pesa Gateway communication failed with status code: " . $response->status());
        }

        return $response->json();
    }


    public function b2cDisburse($phone, $amount, $remarks = "Withdrawal")
{
    // 1. Determine target endpoints based on environment config settings
    $isSandbox = config('services.mpesa.env') === 'sandbox';
    $baseUrl = $isSandbox 
        ? 'https://sandbox.safaricom.co.ke' 
        : 'https://api.safaricom.co.ke';
        
    $url = $baseUrl . '/mpesa/b2c/v1/paymentrequest';

    // 2. Fetch token via your existing accurate generation method
    $token = $this->generateAccessToken($baseUrl);

    if (!$token) {
        Log::error('B2C Authorization Failed: Unable to fetch valid token.');
        return ['ResponseCode' => '1', 'ResponseDescription' => 'Internal Authorization Token Failure'];
    }

    // Format phone cleanly to 254...
    $formattedPhone = preg_replace('/^(07|01)/', '254$1', str_replace('+', '', $phone));

    $payload = [
        'InitiatorName' => env('MPESA_B2C_INITIATOR'), 
        'SecurityCredential' => env('MPESA_B2C_SECURITY_CREDENTIAL'),
        'CommandID' => 'BusinessPayment', // Options: 'SalaryPayment', 'BusinessPayment'
        'Amount' => round($amount),
        'PartyA' => env('MPESA_B2C_SHORTCODE'), 
        'PartyB' => $formattedPhone,
        'Remarks' => $remarks,
        'QueueTimeOutURL' => url('/api/webhook/mpesa-b2c-timeout'),
        'ResultURL' => url('/api/webhook/mpesa-b2c-callback'),
        'Occasion' => 'Savings Withdrawal'
    ];

    $response = Http::withToken($token)
        ->withHeaders([
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ])
        ->post($url, $payload);
        
    return $response->json();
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

        $response = Http::withBasicAuth($consumerKey, $consumerSecret)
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
}