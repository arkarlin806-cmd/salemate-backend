<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Mail\PasswordResetOtpMail;
use App\Models\PasswordResetOtp;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class PasswordResetOtpController extends Controller
{
    public function sendOtp(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ]);

        $email = strtolower(trim($validated['email']));

        $user = User::where('email', $email)->first();

        // Do not reveal whether an email address is registered.
        $genericResponse = [
            'success' => true,
            'message' => 'If this email is registered, a password reset code will be sent.',
        ];

        if (!$user) {
            return response()->json($genericResponse);
        }

        $existing = PasswordResetOtp::where('email', $email)->first();

        // Resend cooldown: 60 seconds.
        if (
            $existing &&
            $existing->last_sent_at &&
            $existing->last_sent_at->gt(now()->subSeconds(60))
        ) {
            return response()->json($genericResponse);
        }

        $otp = (string) random_int(100000, 999999);

        PasswordResetOtp::updateOrCreate(
            ['email' => $email],
            [
                'otp_hash' => Hash::make($otp),
                'expires_at' => now()->addMinutes(10),
                'last_sent_at' => now(),
                'attempts' => 0,
            ]
        );

        try {
            Mail::to($email)->send(
                new PasswordResetOtpMail($otp)
            );
        } catch (Throwable $e) {
            PasswordResetOtp::where('email', $email)->delete();

            Log::error('Password reset OTP email failed.', [
                'exception' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Unable to send the reset code. Please try again later.',
            ], 503);
        }

        return response()->json($genericResponse);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'otp' => ['required', 'digits:6'],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
        ]);

        $email = strtolower(trim($validated['email']));

        $resetSuccessful = DB::transaction(function () use ($validated, $email) {
            $record = PasswordResetOtp::where('email', $email)
                ->lockForUpdate()
                ->first();

            if (!$record) {
                return false;
            }

            if (
                $record->expires_at->isPast() ||
                $record->attempts >= 5
            ) {
                $record->delete();
                return false;
            }

            if (!Hash::check($validated['otp'], $record->otp_hash)) {
                $record->increment('attempts');

                if ($record->fresh()->attempts >= 5) {
                    $record->delete();
                }

                return false;
            }

            $user = User::where('email', $email)->lockForUpdate()->first();

            if (!$user) {
                $record->delete();
                return false;
            }

            $user->forceFill([
                'password' => Hash::make($validated['password']),
                'remember_token' => Str::random(60),
            ])->save();

            $record->delete();

            return true;
        });

        if (!$resetSuccessful) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid or expired OTP.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Password reset successful. Please log in with your new password.',
        ]);
    }
}
