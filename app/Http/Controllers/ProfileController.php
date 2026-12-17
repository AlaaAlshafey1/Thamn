<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): View
    {
        return view('profile.edit', [
            'user' => $request->user(),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validated();
        unset($data['image']);

        if ($request->hasFile('image') && $request->file('image')->isValid()) {
            $usersDir = public_path('uploads/users');
            if (!\Illuminate\Support\Facades\File::exists($usersDir)) {
                \Illuminate\Support\Facades\File::makeDirectory($usersDir, 0755, true);
            }

            if ($user->image && is_file($usersDir . '/' . $user->image)) {
                @unlink($usersDir . '/' . $user->image);
            }

            $file = $request->file('image');
            $name = time() . '_' . \Illuminate\Support\Str::random(6) . '.' . $file->getClientOriginalExtension();
            $file->move($usersDir, $name);
            $data['image'] = $name;
        }

        $user->fill($data);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        // مزامنة المدينة مع وثيقة الإقرار إن وجدت
        if ($user->declaration && !empty($data['city'])) {
            $user->declaration->update(['city' => $data['city']]);
        }

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
