<?php

namespace common\components;

use Yii;

/**
 * PIN login and signed-token helpers shared by the packing app (ApiController)
 * and the staff app (StaffApiController). Both accept the same rotating PackingCode.
 */
trait PackingAuthTrait
{
    protected function packingLogin()
    {
        $max_failed_logins = 5;
        $lock_seconds = 600;
        $request = Yii::$app->request;
        $response = Yii::$app->response;
        if (!$request->isPost) {
            $response->statusCode = 405;
            return ['flag' => false, 'error' => 'Method not allowed'];
        }

        $cache_key = 'packing_login_fail_' . $request->userIP;
        $failed = (int)Yii::$app->cache->get($cache_key);
        if ($failed >= $max_failed_logins) {
            $response->statusCode = 429;
            return ['flag' => false, 'error' => 'Too many attempts. Try again in 10 minutes.'];
        }

        if (empty(Yii::$app->params['packingAppSecret'])) {
            $response->statusCode = 503;
            return ['flag' => false, 'error' => 'Packing app is not configured on the server'];
        }

        $body = $this->packingJsonBody();
        $code = isset($body['code']) ? (string)$body['code'] : (string)$request->post('code', '');

        if (!PackingCode::matches($code)) {
            Yii::$app->cache->set($cache_key, $failed + 1, $lock_seconds);
            $response->statusCode = 401;
            return ['flag' => false, 'error' => 'Wrong code'];
        }

        Yii::$app->cache->delete($cache_key);
        $expires_at = time() + (int)(Yii::$app->params['packingTokenTtl'] ?? 43200);
        return ['flag' => true, 'token' => $this->packingMakeToken($expires_at), 'expires_at' => $expires_at];
    }

    protected function packingMakeToken($expires_at)
    {
        $payload = (string)$expires_at;
        return base64_encode($payload) . '.' . hash_hmac('sha256', $payload, (string)Yii::$app->params['packingAppSecret']);
    }

    protected function packingTokenValid($token)
    {
        if (!is_string($token) || strpos($token, '.') === false) {
            return false;
        }
        list($encoded, $signature) = explode('.', $token, 2);
        $payload = base64_decode($encoded, true);
        if ($payload === false || !ctype_digit($payload)) {
            return false;
        }
        $secret = (string)(Yii::$app->params['packingAppSecret'] ?? '');
        if ($secret === '') {
            return false;
        }
        $expected = hash_hmac('sha256', $payload, $secret);
        return hash_equals($expected, $signature) && (int)$payload > time();
    }

    protected function packingRequestToken()
    {
        $headers = Yii::$app->request->headers;
        // Some Apache/FastCGI setups strip Authorization, so a custom header is accepted too.
        $token = $headers->get('X-Packing-Token');
        if ($token) {
            return $token;
        }
        $auth = (string)$headers->get('Authorization');
        return (stripos($auth, 'Bearer ') === 0) ? trim(substr($auth, 7)) : null;
    }

    protected function packingJsonBody()
    {
        $data = json_decode((string)Yii::$app->request->rawBody, true);
        return is_array($data) ? $data : [];
    }

    protected function packingCsvToInts($value)
    {
        if (!is_array($value)) {
            $value = ($value === null || $value === '') ? [] : explode(',', (string)$value);
        }
        $ints = [];
        foreach ($value as $v) {
            if (is_numeric($v) && (int)$v > 0) {
                $ints[] = (int)$v;
            }
        }
        return array_values(array_unique($ints));
    }
}
