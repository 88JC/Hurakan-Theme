<?php

namespace Pterodactyl\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Pterodactyl\Contracts\Repository\SettingsRepositoryInterface;
use Pterodactyl\Models\User;

class HurakanDevices
{
    public function __construct(private SettingsRepositoryInterface $settings) {}

    private function key(User $user): string
    {
        return 'hk.devices.'.$user->uuid;
    }

    private function current(Request $request): string
    {
        return hash_hmac('sha256', $request->session()->getId(), config('app.key'));
    }

    private function active(User $user): array
    {
        $since = time() - config('session.lifetime') * 60;
        return array_filter(Cache::get($this->key($user), []), fn ($row) => $row['seen'] > $since);
    }

    public function notices(User $user): array
    {
        return Cache::get($this->key($user).'.alerts', []);
    }

    public function track(Request $request, bool $login = false, bool $logout = false): void
    {
        $user = $request->user();
        if (!$user || !$request->hasSession()) return;
        $key = $this->key($user);
        $id = $this->current($request);
        if (!$login && !$logout && ($this->active($user)[$id]['seen'] ?? 0) > time()-60) return;
        $agent = Str::limit((string) $request->userAgent(), 220);
        $ip = $request->ip();
        Cache::lock($key.'.lock', 10)->block(2, function () use ($id,$key,$user,$logout,$request,$agent,$ip) {
            $rows = $this->active($user);
            unset($rows[$id]);
            if (!$logout) {
                $rows[$id] = ['agent'=>$agent, 'ip'=>$ip, 'seen'=>time(),
                    'token'=>Crypt::encryptString($request->session()->getId())];
            }
            Cache::put($key, $rows, config('session.lifetime')*60);
        });
        if (!$login) return;
        $cookie = 'hk_browser_'.$user->id;
        $known = $request->cookie($cookie);
        if (is_string($known) && Cache::has($key.'.known.'.hash('sha256',$known))) return;
        $device = Str::random(48);
        Cookie::queue($cookie,$device,60*24*90,'/',null,$request->isSecure(),true,false,'lax');
        Cache::put($key.'.known.'.hash('sha256',$device),true,90*86400);
        $notice = ['id'=>'login-'.Str::uuid(), 'title'=>'New browser sign-in',
            'text'=>$ip.' · '.$agent, 'at'=>now()->toIso8601String()];
        Cache::put($key.'.alerts',array_slice(array_merge([$notice],$this->notices($user)),0,10),30*86400);
        if ($this->settings->get($key.'.email') === '1') {
            Mail::raw("A new browser signed in at ".$notice['at'].".\n".$notice['text'].
                "\nIf you do not recognize it, review Account → Devices and change your password.",
                fn ($mail) => $mail->to($user->email)->subject('New browser sign-in'));
        }
    }

    public function manage(Request $request)
    {
        $user = $request->user();
        abort_unless($user,403);
        $key = $this->key($user);
        $id = $this->current($request);
        if ($request->isMethod('post')) {
            $data = $request->validate(['id'=>'required_without:email|string|size:64','email'=>'required_without:id|boolean']);
            if (isset($data['id'])) {
                abort_if(hash_equals($id,$data['id']),409);
                Cache::lock($key.'.lock',10)->block(3,function () use ($key,$user,$data,$request) {
                    $rows = $this->active($user);
                    $target = $data['id'];
                    abort_unless(isset($rows[$target]),404);
                    $session = Crypt::decryptString($rows[$target]['token']);
                    abort_if($session === $request->session()->getId(),409);
                    $user->setRememberToken(Str::random(60));
                    $user->saveOrFail();
                    abort_unless($request->session()->getHandler()->destroy($session),409);
                    unset($rows[$target]);
                    Cache::put($key,$rows,config('session.lifetime')*60);
                });
            } else {
                $this->settings->set($key.'.email',$data['email'] ? '1' : '0');
            }
        }
        $sessions = [];
        foreach (array_reverse($this->active($user),true) as $token => $row) {
            unset($row['token']);
            $sessions[] = $row + ['id'=>$token,'current'=>$token === $id];
        }
        return response()->json(['sessions'=>$sessions,'email'=>$this->settings->get($key.'.email') === '1'])
            ->header('Cache-Control','private, no-store');
    }
}
