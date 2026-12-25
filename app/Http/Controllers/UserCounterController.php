<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Traits\ApiResponses;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use App\Http\Requests\UpdateInfoRequest;
use App\Models\SubscriptionNumber;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\HasApiTokens;

class UserCounterController extends Controller
{
    use ApiResponses;
    public function updateInfo(UpdateInfoRequest $request)
    {
        $privateNumber = $request->private_number;
        $counterType = $request->counter_type;
        $subscriptionNumer = $request->subscription_number;
        $userId =Auth::user()->id;
        if(!$userId || $userId!==$request->user()->id){
            return $this->fail('unAuthenticated', [], 401);
        }
        return DB::transaction(function () use ($privateNumber, $counterType, $subscriptionNumer) {
            try {
            Auth::user()->subscriptionNumbers()->create([
                'subscription_number'=>$subscriptionNumer
            ]);
                Auth::user()->counters()->create([
                    'private_number' => $privateNumber,
                    'counter_type' => $counterType

                ]);
            } catch (QueryException $e) {
                Log::error($e->getMessage());
               return  $this->fail('failed to update your info', [], 500);
            } catch (UniqueConstraintViolationException) {
                return $this->fail('Invalid Credentials', [], 409);
            }
            return $this->success('info updated successfully', [], 201);
        });
    }
}