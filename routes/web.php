
<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Models\User;

Route::get('/email/verify/{id}/{hash}', function (
    Request $request,
    string $id,
    string $hash
) {
    abort_unless($request->hasValidSignature(), 403);

    $user = User::findOrFail($id);

    abort_unless(
        hash_equals(
            sha1($user->getEmailForVerification()),
            $hash
        ),
        403
    );

    if (! $user->hasVerifiedEmail()) {
        $user->markEmailAsVerified();
    }

    return redirect(
        config('frontend.url') . '/email-verified'
    );
})->middleware('throttle:6,1')
    ->name('verification.verify');
