<?php
use App\Http\Controllers\UserController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\UserCounterController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Http;

Route::middleware('auth:sanctum')->group(function () {

    Route::post('/logout', [AuthController::class, 'logout']);
    Route::post('/me', [AuthController::class, 'me']);
    Route::post('/change-password', [AuthController::class, 'changePassword']);
    Route::post('/verify-change-password-code', [AuthController::class, 'verifyChangePasswordCode']);
    Route::post('/resend-change-password-code', [AuthController::class, 'resendChangePasswordCode']);
    Route::post('/change-old-password', [AuthController::class, 'changeOldPassword']);
    Route::post('/update-info', [UserCounterController::class, 'updateInfo']);
});
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login'])->name('login');
Route::post('/resend-login-code', [AuthController::class, 'resendLoginCode']);
Route::post('/resend-registration-code', [AuthController::class, 'resendRegistrationCode']);
Route::post('/verify-login', [AuthController::class, 'verifyLogin']);
Route::post('/verify-registration', [AuthController::class, 'verifyRegistration']);
Route::post('/forgot-password', [AuthController::class, 'forgotPassword']);
Route::post('/verify-forgot-password-code', [AuthController::class, 'verifyforgotPasswordCode']);
Route::post('/set-new-password', [AuthController::class, 'setNewPassword']);
// Route::get('/sms', function (Request $request) {
//     $phone = '0986028411';
//     $otpCode = random_int(10000, 99999);
//     $response = Http::withoutVerifying()->asJson()->withHeaders([
//         'x-api-key' => env('TEXTBEE_API_KEY'),
//         'Content-Type' => 'application/json',
//     ])
//         ->post('https://api.textbee.dev/api/v1/gateway/send-sms', [
//             'deviceId' => env('TEXTBEE_DEVICE_ID'),
//             'recipients' => [$phone],
//             'message' => "كود التحقق الخاص بك هو:$otpCode",
//         ]);

//     if ($response->successful()) {
//         return response()->json(['message' => 'SMS Sent  successfully!']);
//     }

//     return response()->json(['error' => 'Failed to Send message.', 'details' => $response->json()], 500);
// });