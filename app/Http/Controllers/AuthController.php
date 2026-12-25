<?php
namespace App\Http\Controllers;

use App\Exceptions\CoolDownException;
use App\Exceptions\DeliveryException;
use App\Http\Requests\LoginUserRequest;
use App\Traits\ApiResponses;
use Illuminate\Http\Request;
use App\Models\User;
use App\Http\Requests\StoreUserRequest;
use App\Models\ChallengeCode;
use App\Providers\Services\Auth\ChallengeService;
use App\Providers\Services\Auth\OtpService;
use Exception;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
class AuthController extends Controller
{
    use ApiResponses;
    public function __construct(protected OtpService $otpService, protected ChallengeService $challengeService)
    {
    }
    public function register(StoreUserRequest $request)//create account
    {
        $currentUser = User::where('phone', $request->phone)->first();
        if ($currentUser && $currentUser->phone_verified_at !== null) {
            return $this->fail('phone already exists', [], 409);
        } else if ($currentUser && $currentUser->phone_verified_at === null) {
            return $this->fail('phone already exists but not verified, please verify your phone', [], 409);
        }
        try {
            $user = User::create([
                'first_name' => $request->first_name,
                'middle_name' => $request->middle_name,
                'last_name' => $request->last_name,
                'password' => bcrypt($request->password),
                'phone' => $request->phone
            ]);
        } catch (UniqueConstraintViolationException $e) {
            return $this->fail('phone already exists', [], 409);//409 conflict code
        } catch (Exception $e) {
            return $this->fail('Failed to create user try again later', [], 503);//interal server error
        }
        try {
            $this->otpService->sendOtp($user->phone, 'register');
        } catch (DeliveryException $e) {
            return $this->fail($e->getMessage(), ['can_resend_after' => (int) config('otp.otp_code_last_sent_period', 1) * 60], 503);
        } catch (CoolDownException $e) {
            return $this->fail('Too many Requests', [], 429);
        }
        try {
            $challengeId = $this->challengeService->createChallenge($user, 'register');
        } catch (Exception) {
            $this->otpService->InvalidateAllCodesByPurpose($user->phone, 'register');
            return $this->fail('Failed to create challenge', [], 503);
        }
        return $this->success('OTP sent successfully', [
            'challenge_id' => $challengeId,
            'can_resend_after' => (int) config('otp.otp_code_last_sent_period', 1) * 60,
            'otp_expires_in' => (int) config('otp.otp_code_ttl_minutes', 5) * 60,
        ], 200);







        //return dd($request->all());


    }

    public function login(LoginUserRequest $request)//login
    {
        return DB::transaction(function () use ($request) {
            $user = User::where('phone', $request->phone)->first();
            if (!$user || !Hash::check($request->password, $user->password)) {
                return $this->fail('Invalid credentials', [], 422);
            }
            if ($user->phone_verified_at === null) {
                return $this->fail('phone not verified,please verify your phone', [], 422);
            }
            try {

                $this->otpService->sendOtp($user->phone, 'login');
            } catch (DeliveryException $e) {
                return $this->fail($e->getMessage(), [], 503);
            } catch (CoolDownException $e) {
                return $this->fail('Too many Requests', [], 429);
            }
            try {

                $challengeId = $this->challengeService->createChallenge($user, 'login');
            } catch (Exception $e) {
                $this->otpService->InvalidateAllCodesByPurpose($user->phone, 'login');
                return $this->fail('Failed to create challenge' . $e, [], 503);
            }
            return $this->success('OTP sent successfully', [
                'challenge_id' => $challengeId,
                'can_resend_after' => (int) config('otp.otp_code_last_sent_period', 1) * 60,
                'otp_expires_in' => (int) config('otp.otp_code_ttl_minutes', 5) * 60,
            ], 200);
        });

    }
    public function changePassword(Request $request)
    {
        $user = $request->user();
        $current_password = $request->current_password;
        if (!Hash::check($current_password, $user->password)) {
            return $this->fail('Invalid Credentials', [], 422);
        }
        try {
            $this->otpService->sendOtp($user->phone, 'change-password');
        } catch (DeliveryException $e) {
            return $this->fail($e->getMessage(), ['can_resend_after' => (int) config('otp.otp_code_last_sent_period', 1) * 60], 503);
        } catch (CoolDownException $e) {
            return $this->fail('Too many Requests', [], 429);
        }
        try {
            $challengeId = $this->challengeService->createChallenge($user, 'change-password');
        } catch (Exception) {
            $this->otpService->InvalidateAllCodesByPurpose($user->phone, 'change-password');
            return $this->fail('somthing went wrong please try again', [], 503);
        }
        return $this->success('OTP sent successfully', [
            'challenge_id' => $challengeId,
            'can_resend_after' => (int) config('otp.otp_code_last_sent_period', 1) * 60,
            'otp_expires_in' => (int) config('otp.otp_code_ttl_minutes', 5) * 60,
        ], 200);

    }
    public function verifyChangePasswordCode(Request $request)
    {
        $challengeId = $request->challenge_id;
        $otpCode = $request->otp_code;
        $challenge = ChallengeCode::where('id', hash('sha256', $challengeId))->where('purpose', 'change-password')->first();
        if (!$challenge) {
            return $this->fail('Invalid or expired code', [], 422);
        }
        $user = User::find($challenge->user_id);
        if (!$user || $user->phone_verified_at === null) {//put it first so a null user can't be checked and throw an error 
            return $this->fail('Invalid or expired code', [], 422);
        }
        if ($user->id !== $request->user()->id) {
            return $this->fail('Invalid or expired code', [], 422);
        }

        $challenge = $this->challengeService->verifyChallenge('change-password', $challengeId);
        if ($challenge == 'Invalid') {
            return $this->fail('Invalid or expired code', [], 422);
        }
        if ($challenge == "Challenge attempts exceeded") {
            return $this->fail('Maximum Challenge attempts exceeded ', [], 429);
        }

        $otpValid = $this->otpService->verifyOtp($user->phone, 'change-password', $otpCode);
        if ($otpValid == 'Maximum OTP attempts exceeded') {
            return $this->fail('Maximum OTP attempts exceeded', [], 429);
        }
        if ($otpValid == 'Invalid') {
            $this->challengeService->updateAttempts($challenge);
            return $this->fail('Invalid or expired code', [], 422);
        }
        if (!$this->challengeService->consume($challenge)) {
            return $this->fail('Invalid or expired code', [], 422);
        }
        try {
            $confirmationChallengeId = $this->challengeService->createChallenge($user, 'change-password-confirmation');
        } catch (Exception) {
            return $this->fail('Something went wrong please start again', [], 503);
        }
        return $this->success('OTP verified successfully', ['challenge_id' => $confirmationChallengeId, 'challenge_expires_in' => (int) config('challenge.challenge_code_expires_in_minutes', 10) * 60], 200);
    }

    public function verifyLogin(Request $request)
    {
        $challengeId = $request->challenge_id;
        $otpCode = $request->otp_code;
        $verfiedChallenge = $this->challengeService->verifyChallenge('login', $challengeId);
        if ($verfiedChallenge == 'Invalid') {
            return $this->fail('Invalid or expired code', [], 422);
        }
        if ($verfiedChallenge == 'Challenge attempts exceeded') {
            return $this->fail('Maximum Challenge attempts exceeded ', [], 429);
        }
        $user = User::find($verfiedChallenge->user_id);

        if (!$user || $user->phone_verified_at === null) {
            return $this->fail('Invalid or expired code', [], 422);
        }

        $otpValid = $this->otpService->verifyOtp($user->phone, 'login', $otpCode);

        if ($otpValid !== 'Valid') {
            $this->challengeService->updateAttempts($verfiedChallenge);
            return $this->fail('Invalid or expired code', [], 422);
        }
        if (!$this->challengeService->consume($verfiedChallenge)) {
            return $this->fail('Invalid or expired code', [], 422);
        }
        $token = $user->createToken('token for' . $user->first_name)->plainTextToken;
        return $this->success('User Loggen in Successfully', [
            'user' => $user->only('id', 'first_name', 'middle_name', 'last_name', 'phone'),
            'token' => $token,
            'token_type' => 'Bearer'
        ], 200);

    }

    public function verifyRegistration(Request $request)
    {
        $challengeId = $request->challenge_id;
        $otpCode = $request->otp_code;

        $verifiedChallenge = $this->challengeService->verifyChallenge('register', $challengeId);
        if ($verifiedChallenge === 'Invalid' || $verifiedChallenge == "Challenge attempts exceeded") {
            return $this->fail('Invalid or expired code', [], 422);
        }
        $user = User::find($verifiedChallenge->user_id);
        if (!$user || $user->phone_verified_at !== null) {
            return $this->fail('Invalid or expired code', [], 422);
        }
        $otpValid = $this->otpService->verifyOtp($user->phone, 'register', $otpCode);

        if ($otpValid !== 'Valid') {
            $this->challengeService->updateAttempts($verifiedChallenge);
            return $this->fail('Invalid or expired code', [], 422);
        }


        if (!$this->challengeService->consume($verifiedChallenge)) {
            return $this->fail('Invalid or expired code', [], 422);
        }
        if (!$this->verifyphone($user->id)) {
            return $this->fail('Invalid or expired code', [], 422);
        }
        $token = $user->createToken('token for' . $user->first_name)->plainTextToken;
        return $this->success('user registered successfully', ['token' => $token, 'token_type' => 'Bearer'], 201);
    }
    public function verifyphone(int $userId)
    {
        $count = User::where('id', $userId)->whereNull('phone_verified_at')->update(['phone_verified_at' => now()]);
        return $count == 1 ? true : false;
    }
    public function resendLoginCode(Request $request)
    {
        $challengeId = $request->challenge_id;

        $verifiedChallenge = $this->challengeService->verifyChallenge('login', $challengeId);
        if ($verifiedChallenge == 'Invalid') {
            return $this->fail('Invalid or expired challenge, please log in again', [], 422);
        }
        if ($verifiedChallenge == 'Challenge attempts exceeded') {
            return $this->fail('Maximum Challenge attempts exceeded ', [], 429);
        }
        $user = User::find($verifiedChallenge->user_id);
        if (!$user) {
            return $this->fail('User not found', [], 422);
        }
        if ($user->phone_verified_at === null) {
            return $this->fail('Phone not verified, please verify your phone', [], 401);
        }
        try {
            $this->otpService->sendOtp($user->phone, 'login');
        } catch (DeliveryException $e) {
            return $this->fail($e->getMessage(), [], 503);
        } catch (CoolDownException $e) {
            return $this->fail($e->getMessage(), ['can_resend_after' => (int) config('otp.otp_code_last_sent_period', 1) * 60], 429);
        }
        return $this->success('OTP sent successfully', ['challenge_id' => $challengeId, 'can_resend_after' => (int) config('otp.otp_code_last_sent_period', 1) * 60], 200);
    }
    public function resendChangePasswordCode(Request $request)
    {
        $challengeId = $request->challenge_id;

        $verifiedChallenge = $this->challengeService->verifyChallenge('change-password', $challengeId);
        if ($verifiedChallenge == 'Invalid') {
            return $this->fail('Invalid or expired challenge, please log in again', [], 422);
        }
        if ($verifiedChallenge == 'Challenge attempts exceeded') {
            return $this->fail('Maximum Challenge attempts exceeded ', [], 429);
        }
        if ($verifiedChallenge->user_id !== $request->user()->id) {
            return $this->fail('Invalid or expired challenge', [], 422);
        }
        $user = $request->user();
        if ($user->phone_verified_at === null) {
            return $this->fail('phone not verified, please verify your phone', [], 401);
        }
        try {
            $this->otpService->sendOtp($user->phone, 'change-password');
        } catch (DeliveryException $e) {
            return $this->fail($e->getMessage(), [], 503);
        } catch (CoolDownException $e) {
            return $this->fail($e->getMessage(), ['can_resend_after' => (int) config('otp.otp_code_last_sent_period', 1) * 60], 429);
        }
        return $this->success('OTP sent successfully', ['challenge_id' => $challengeId, 'can_resend_after' => (int) config('otp.otp_code_last_sent_period', 1) * 60, 'otp_expires_in' => (int) config('otp.otp_code_ttl_minutes', 5) * 60], 200);

    }
    public function resendRegistrationCode(Request $request)
    {
        $phone = $request->phone;
        $user = User::where('phone', $phone)->first();
        if (!$user) {
            return $this->fail('User not found', [], 409);
        }
        if ($user->phone_verified_at !== null) {
            return $this->fail('Phone already verified, please log in', [], 401);
        }
        try {
            $this->otpService->sendOtp($user->phone, 'register');
        } catch (DeliveryException $e) {
            return $this->fail($e->getMessage(), [], 503);
        } catch (CoolDownException $e) {
            return $this->fail($e->getMessage(), ['can_resend_after' => (int) config('otp.otp_code_last_sent_period', 1) * 60], 429);
        }
        try {
            $challengeId = $this->challengeService->createChallenge($user, 'register');

        } catch (Exception) {
            $this->otpService->InvalidateAllCodesByPurpose($user->phone, 'register');
            return $this->fail('Failed to create challenge please try again', [], 503);

        }
        return $this->success('OTP sent successfully', ['challenge_id' => $challengeId, 'can_resend_after' => (int) config('otp.otp_code_last_sent_period', 1) * 60], 200);
    }

    public function forgotPassword(Request $request)
    {
        $phone = $request->phone;
        $user = User::where('phone', $phone)->first();
        if (!$user) {
            return $this->success('Otp Sent Successfully if an account exists', ['can_resend_after' => (int) config('otp.otp_code_last_sent_period', 1) * 60, 'expires_in' => (int) config('otp.otp_code_ttl_minutes') * 60], 200);
        }
        if ($user->phone_verified_at === null) {
            return $this->success('Otp Sent Successfully if an account exists', ['can_resend_after' => (int) config('otp.otp_code_last_sent_period', 1) * 60, 'expires_in' => (int) config('otp.otp_code_ttl_minutes') * 60], 200);
        }
        try {

            $this->challengeService->invalidateAllChallengesByPurpose($user, 'reset');
            $challengeId = $this->challengeService->createChallenge($user, 'reset');
        } catch (Exception) {
            return $this->success('Otp Sent Successfully if an account exists', ['can_resend_after' => (int) config('otp.otp_code_last_sent_period', 1) * 60, 'expires_in' => (int) config('otp.otp_code_ttl_minutes') * 60], 200);
        }
        try {
            $this->otpService->sendOtp($user->phone, 'reset');
        } catch (DeliveryException $e) {
            return $this->success('Otp Sent Successfully if an account exists', ['can_resend_after' => (int) config('otp.otp_code_last_sent_period', 1) * 60, 'expires_in' => (int) config('otp.otp_code_ttl_minutes') * 60], 200);
        } catch (CoolDownException $e) {
            return $this->success('Otp Sent Successfully if an account exists', ['can_resend_after' => (int) config('otp.otp_code_last_sent_period', 1) * 60, 'expires_in' => (int) config('otp.otp_code_ttl_minutes') * 60], 200);
        }
        return $this->success('Otp Sent Successfully if an account exists', ['challenge_id' => $challengeId, 'can_resend_after' => (int) config('otp.otp_code_last_sent_period', 1) * 60, 'expires_in' => (int) config('otp.otp_code_ttl_minutes') * 60], 200);
    }
    public function verifyforgotPasswordCode(Request $request)
    {
        $otpCode = $request->otp_code;
        $phone = $request->phone;
        $user = User::where('phone', $phone)->first();
        if (!$user) {
            return $this->fail('Invalid or expired code', [], 401);
        }
        if ($user->phone_verified_at === null) {
            return $this->fail('Invalid or expired code', [], 401);
        }
        $otpValid = $this->otpService->verifyOtp($user->phone, 'reset', $otpCode);

        if ($otpValid !== 'Valid') {
            return $this->fail('Invalid or expired code', [], 401);
        }
        try {
            $challengeId = $this->challengeService->createChallenge($user, 'reset');
        } catch (Exception) {
            return $this->fail('Something went wrong please request a new code', [], 503);
        }
        return $this->success('OTP verified successfully', ['reset_token' => $challengeId, 'challenge_expires_in' => (int) config('challenge.challenge_code_expires_in_minutes') * 60], 200);
    }
    public function setNewPassword(Request $request)
    {
        $challengeCode = $request->reset_token;
        $newPassword = $request->new_password;

        $verifiedChallenge = $this->challengeService->verifyChallenge('reset', $challengeCode);
        if ($verifiedChallenge == 'Invalid') {
            return $this->fail('Invalid or expired reset token', [], 401);
        }
        if ($verifiedChallenge == 'Challenge attempts exceeded') {
            return $this->fail('Invalid or expired reset token', [], 401);
        }
        $user = User::where('id', $verifiedChallenge->user_id)->first();
        if (!$user || $user->phone_verified_at === null) {
            return $this->fail('Invalid or expired reset token', [], 401);
        }
        try {
            return DB::transaction(function () use ($verifiedChallenge, $user, $newPassword) {

                if (!$this->challengeService->consume($verifiedChallenge)) {
                    return $this->fail('Invalid or expired reset token', [], 401);
                }
                $user->update(['password' => bcrypt($newPassword)]);
                $user->tokens()->delete();
                $this->challengeService->InvalidateAllChallenges($user);
                $this->otpService->InvalidateAllCodes($user->phone);
                return $this->success('Password updated successfully please login again', [], 200);

            });
        } catch (Exception) {
            $this->fail('Something went wrong please try again', [], 503);
        }
    }
    public function changeOldPassword(Request $request)
    {
        $challengeCode = $request->challenge_id;
        $newPassword = $request->new_password;

        $verifiedChallenge = $this->challengeService->verifyChallenge('change-password-confirmation', $challengeCode);
        if ($verifiedChallenge == 'Invalid') {
            return $this->fail('Invalid or expired change password token', [], 422);
        }
        if ($verifiedChallenge == 'Challenge attempts exceeded') {
            return $this->fail('Invalid or expired change password token', [], 422);
        }
        if ($request->user()->id !== $verifiedChallenge->user_id) {
            return $this->fail('Invalid or expired change password token', [], 422);
        }
        $oldPassword = $request->user()->password;
        if (Hash::check($newPassword, $oldPassword)) {
            return $this->fail('New password cannot be the same as the old password', [], 422);
        }
        $user = User::where('id', $verifiedChallenge->user_id)->first();
        if (!$user || $user->phone_verified_at === null) {
            return $this->fail('Invalid or expired change password token', [], 422);
        }
        try {
            return DB::transaction(function () use ($verifiedChallenge, $user, $newPassword) {

                if (!$this->challengeService->consume($verifiedChallenge)) {
                    return $this->fail('Invalid or expired change password token', [], 422);
                }
                $user->update(['password' => bcrypt($newPassword)]);
                $user->tokens()->delete();
                $this->challengeService->InvalidateAllChallenges($user);
                $this->otpService->InvalidateAllCodes($user->phone);
                return $this->success('Password updated successfully please login again', [], 200);

            });
        } catch (Exception) {
            return $this->fail('Something went wrong please try again', [], 503);
        }
    }
    public function logout(Request $request)//logout
    {
        $request->user()->currentAccessToken()->delete();
        return $this->success('uesr logged out successfully', []);
    }
    public function me(Request $request){
        $fname=Auth()->user()->first_name;
        $mname=Auth()->user()->middle_name;
        $lname=Auth()->user()->last_name;
        $phone=Auth()->user()->phone;

        return $this->success('user info',['first name'=>$fname,'middle name'=>$mname,'last name'=>$lname,'phone'=>$phone],200);
    }

}
