<?php

namespace common\components;

use Yii;

/**
 * Rotating 4-digit unlock code for the packing app, stored in a JSON file.
 * A new code is generated on first use after the current one expires.
 */
class PackingCode
{
  const LIFETIME_SECONDS = 1800;
  const FILE = '@backend/runtime/packing_code.json';

  /**
   * @return array{code: string, expires_at: int}
   */
  public static function current()
  {
    $path = Yii::getAlias(self::FILE);
    $handle = fopen($path, 'c+');
    if ($handle === false) {
      throw new \RuntimeException('Cannot open packing code file');
    }
    try {
      // Exclusive lock so two requests at expiry don't write different codes.
      flock($handle, LOCK_EX);
      $data = json_decode((string)stream_get_contents($handle), true);
      if (
        is_array($data)
        && isset($data['code'], $data['expires_at'])
        && preg_match('/^\d{4}$/', (string)$data['code'])
        && (int)$data['expires_at'] > time()
      ) {
        return ['code' => (string)$data['code'], 'expires_at' => (int)$data['expires_at']];
      }

      $fresh = [
        'code' => str_pad((string)random_int(0, 9999), 4, '0', STR_PAD_LEFT),
        'expires_at' => time() + self::LIFETIME_SECONDS,
      ];
      ftruncate($handle, 0);
      rewind($handle);
      fwrite($handle, json_encode($fresh));
      fflush($handle);
      return $fresh;
    } finally {
      flock($handle, LOCK_UN);
      fclose($handle);
    }
  }

  public static function matches($code)
  {
    return is_string($code) && $code !== '' && hash_equals(self::current()['code'], $code);
  }
}
