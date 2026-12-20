<!DOCTYPE html>
<html>

<head>
    <meta charset="UTF-8">
    <title>Password Reset OTP</title>
</head>

<body style="font-family: Arial, sans-serif; background:#f4f4f7; padding:30px;">
    <div style="max-width:500px;margin:auto;background:white;padding:30px;border-radius:12px;">
        <h2>Password Reset Request</h2>

        <p>You requested to reset your password.</p>

        <p>Your verification code is:</p>

        <h1 style="letter-spacing:10px;color:#4f46e5;">
            {{ $otp }}
        </h1>

        <p>This OTP expires in 10 minutes.</p>

        <p>If you did not request this, please ignore this email.</p>
    </div>
</body>

</html>