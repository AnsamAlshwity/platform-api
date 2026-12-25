<?php
namespace App\Providers\Services\Auth;

use App\Models\ChallengeCode;
use App\Models\User;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ChallengeService
{
    public function __construct()
    {

    }
    private function generateChallenge()
    {
        return Str::random(36);
    }
    private function invalidateChallenge(ChallengeCode $challenge)
    {
        ChallengeCode::where('id', $challenge->id)->update(['used_at' => now()]);
    }
    public function invalidateAllChallengesByPurpose(User $user, string $purpose)
    {
        
        $challenges = ChallengeCode::where('user_id', $user->id)->where('purpose', $purpose)->whereNull('used_at')->get();
        foreach ($challenges as $challenge) {
            $this->invalidateChallenge($challenge);
        }
    }
    public function InvalidateAllChallenges(User $user){
        ChallengeCode::where('user_id', $user->id)->whereNull('used_at')->update(['used_at' => now()]);
    }
    public function createChallenge(User $user, string $purpose)
    {
        $challengeId= $this->generateChallenge();
        DB::transaction(function () use ($user, $purpose, $challengeId) {
            $this->invalidateAllChallengesByPurpose($user, $purpose);
            
            ChallengeCode::create([
                'id' => hash('sha256', $challengeId),
                'user_id' => $user->id,
                'purpose' => $purpose,
                'expires_at' => now()->addSeconds((int) (config('challenge.challenge_code_expires_in_minutes',10))*60),
            ]);
            
        });
        return $challengeId;
    }
    public function verifyChallenge(string $purpose, string $challengeId)
    {
            $latestChallenge = ChallengeCode::where('purpose', $purpose)
                ->where('id', hash('sha256', $challengeId))
                ->first();
            if (!$latestChallenge) {
                return 'Invalid';
            }
            if ($latestChallenge->expires_at->isPast()) {
                return 'Invalid';
            }
            if ($latestChallenge->used_at) {
                return 'Invalid';
            }
            if($latestChallenge->attempts >= (int) config('challenge.challenge_code_max_attempts', 5)) {
                return 'Challenge attempts exceeded';
            }
            return $latestChallenge;
        
    }
    public function updateAttempts(ChallengeCode $challenge)
    {
        $challenge->increment('attempts', 1);
        
    }
    public function consume(ChallengeCode $challenge){
        $affectedRows=ChallengeCode::where('id',$challenge->id)->whereNull('used_at')->update(['used_at'=>now()]);
        return $affectedRows == 1 ? true : false;
    }
}