<?php
header('Content-Type: text/plain; charset=UTF-8');
header('Cache-Control: no-store');
$signup = new \LeadMax\TrackYourStats\User\AffiliateSignUp();
$result = $signup->getResult();
if ($result === 'REGISTRATION_CLOSED') http_response_code(403);
elseif ($result === 'RATE_LIMITED') { http_response_code(429); header('Retry-After: 900'); }
elseif ($result === 'SIGNUP_UNAVAILABLE') http_response_code(503);
elseif (in_array($result, ['INVALID_REQUEST', 'HUMAN_CHECK_FAILED'], true)) http_response_code(403);
if (\LeadMax\TrackYourStats\User\SignupProtection::ready()) {
    header('X-Signup-Token: ' . \LeadMax\TrackYourStats\User\SignupProtection::formToken());
}
echo $result;
