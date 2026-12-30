<?php

namespace Pterodactyl\Http\Controllers\Auth;

use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Pterodactyl\Contracts\Repository\SettingsRepositoryInterface;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Models\User;
use Pterodactyl\Rules\Username;
use Pterodactyl\Services\Users\UserCreationService;

class HurakanRegistrationController extends Controller
{
    public function __construct(private SettingsRepositoryInterface $settings)
    {
    }

    private function checkEnabled(): void
    {
        abort_unless((string) $this->settings->get('hurakan::registration', '0') === '1', 404);
    }

    public function index(): View
    {
        $this->checkEnabled();

        return view('auth.hurakan-register');
    }

    public function store(Request $request, UserCreationService $create): RedirectResponse
    {
        $this->checkEnabled();
        $data = $request->validate([
            'name_first' => ['required', 'string', 'max:191'],
            'name_last' => ['required', 'string', 'max:191'],
            'username' => ['required', 'string', 'max:191', new Username()],
            'email' => ['required', 'string', 'email', 'max:191'],
        ]);
        $data['username'] = mb_strtolower($data['username']);
        $data['email'] = mb_strtolower($data['email']);

        // Panel sends its own password setup link when no password is supplied.
        if (!User::query()->where('email', $data['email'])->orWhere('username', $data['username'])->exists()) {
            $create->handle($data + ['root_admin' => false]);
        }

        return redirect()->route('auth.hurakan.register')->with('registration_requested', true);
    }
}
