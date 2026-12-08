<?php

session_start();


function generateCaptcha()
{
    $characters = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    $captcha = '';

    for ($i = 0; $i < 5; $i++) {

        $captcha .=
            $characters[
                random_int(
                    0,
                    strlen($characters) - 1
                )
            ];
    }

    return $captcha;
}


$_SESSION['bpjs_captcha'] =
    generateCaptcha();


echo htmlspecialchars(
    $_SESSION['bpjs_captcha']
);