<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class WebLoginController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            return back()
                ->withErrors(['email' => 'Las credenciales no son válidas.'])
                ->onlyInput('email');
        }

        $request->session()->regenerate();
        $user = Auth::user();

        $user->tokens()->where('name', 'swagger')->delete();
        $request->session()->put(
            'swagger_api_token',
            $user->createToken('swagger')->plainTextToken,
        );

        return redirect()->intended(route('swagger'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = Auth::user();

        $user?->tokens()->where('name', 'swagger')->delete();
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
