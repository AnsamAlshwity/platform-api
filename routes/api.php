<?php
use App\Http\Controllers\UserController;
use App\Http\Controllers\AuthController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Http;


Route::post('/register',[AuthController::class,'register']);
Route::post('/login',[AuthController::class,'login']);
Route::middleware('auth:sanctum')->post('/logout',[AuthController::class,'logout']);
Route::middleware('auth:sanctum')->post('/me',[AuthController::class,'me']);
Route::get('/sms',function(Request $request){
    $phone ='0986028411';
    $otpCode=random_int(10000,99999);
    $response = Http::withoutVerifying()->asJson()->withHeaders([
             'x-api-key' => env('TEXTBEE_API_KEY'),
             'Content-Type' => 'application/json',
 ])
 ->post('https://api.textbee.dev/api/v1/gateway/send-sms', [
 'deviceId' => env('TEXTBEE_DEVICE_ID'),
 'recipients' => [$phone],
 'message'=> "كود التحقق الخاص بك هو:$otpCode",
 ]);

if ($response->successful()) {
 return response()->json(['message' => 'SMS Sent  successfully!']);
 }

 return response()->json(['error' => 'Failed to Send message.', 'details' => $response->json()], 500);
});