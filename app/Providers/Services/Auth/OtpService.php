<?php
namespace App\Providers\Services\Auth;

use App\Exceptions\BusyException;
use App\Exceptions\CoolDownException;
use App\Exceptions\DeliveryException;
use App\Models\OtpCode;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class OtpService
{
    private function generateOtpCode()
    {
        return str_pad(random_int(000000, 999999), 6, '0', STR_PAD_LEFT);
    }
    private function invalidateCode(OtpCode $code)
    {
        $code->update(['used_at' => now()]);
    }
    public function InvalidateAllCodesByPurpose(string $phone, string $purpose)
    {
        $codes = OtpCode::where('phone', $phone)->where('purpose', $purpose)->whereNull('used_at')->get();
        foreach ($codes as $code) {
            $this->invalidateCode($code);
        }
    }
    public function InvalidateAllCodes(string $phone)
    {
        OtpCode::where('phone', $phone)->whereNull('used_at')->update(['used_at' => now()]);
    }
    private function hashCode(string $code): string
    {
        return hash('sha256', $code);
    }
    private function createOtp(string $phone, string $purpose)
    {
        $codePlainText = $this->generateOtpCode();
        try {
            Cache::lock('otp-issue:' . $phone . ',' . $purpose, 10)->block(5, function () use ($codePlainText, $phone, $purpose) {
                DB::transaction(function () use ($codePlainText, $phone, $purpose) {
                    $Latestcode = OtpCode::where('phone', $phone)->where('purpose', $purpose)->orderByDesc('created_at')->lockForUpdate()->first();
                    $codeHash = $this->hashCode($codePlainText);
                    $expiresAt = now()->addMinutes((int) (config('otp.otp_code_ttl_minutes')));
                    //$remainTime = (int) $Latestcode->last_sent_at->copy()->addSeconds(+(int) config('otp.otp_code_last_sent_period', 1) * 60)->diffInSeconds(now(), true);
                    if ($Latestcode && $Latestcode->last_sent_at->copy()->addSeconds((int) (config('otp.otp_code_last_sent_period', 1)) * 60)->isFuture()) {
                        throw new CoolDownException('you can  request a new OTP once per minute ');
                    }
                    $this->InvalidateAllCodesByPurpose($phone, $purpose);
                    OtpCode::create([
                        'code' => $codeHash,
                        'phone' => $phone,
                        'purpose' => $purpose,
                        'expires_at' => $expiresAt,
                        'last_sent_at' => now(),
                    ]);
                });
            });
        } catch (BusyException $e) {
            Log::error('Failed to send OTP code: ' . $e->getMessage());
            throw new BusyException('too many requests, try again later');
        }

        return $codePlainText;
    }
    public function verifyOtp(string $phone, string $purpose, string $code)
    {
        return DB::transaction(function () use ($phone, $purpose, $code) {
            $latestCode = OtpCode::where('phone', $phone)->where('purpose', $purpose)->orderByDesc('created_at')->lockForUpdate()->first();
            $hashedCode = $this->hashCode($code);
            $maxAttempts = (int) config('otp.otp_max_attempts', 5);
            if (!$latestCode) {
                return 'Invalid';
            }
            if ($latestCode->used_at !== null) {
                return 'Invalid';
            }
            if ($latestCode->expires_at->isPast()) {
                return 'Invalid';
            }
            if ($latestCode->attempts >= $maxAttempts) {
                return 'Maximum OTP attempts exceeded';
            }
            if (!hash_equals($hashedCode, $latestCode->code)) {
                $latestCode->increment('attempts');
                return 'Invalid';
            } else {
                $this->invalidateCode($latestCode);
                return 'Valid';
            }
        });
    }
    public function sendOtp(string $phone, string $purpose)
    {
        $otpCode = $this->createOtp($phone, $purpose);
        try {
            $response = Http::withoutVerifying()->asJson()->withHeaders([
                'x-api-key' => env('TEXTBEE_API_KEY'),
                'Content-Type' => 'application/json',
            ])
                ->post('https://api.textbee.dev/api/v1/gateway/send-sms', [
                    'deviceId' => env('TEXTBEE_DEVICE_ID'),
                    'recipients' => [$phone],
                    'message' => "كود التحقق الخاص بك هو:$otpCode",
                ]);
        }catch(ConnectionException){
            throw new DeliveryException('Failed to send OTP code please try again');
        }
        if ($response->failed()) {
            Log::error($response->body());
            throw new DeliveryException('Failed to send OTP code please try again');
        }
    }
}