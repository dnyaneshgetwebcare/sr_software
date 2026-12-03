<?php

namespace common\components;

use Yii;

/**
 * Rotating 4-digit unlock code for the packing app, stored in a JSON file.
 * A new code is generated on first use after the current one expires,
 * or on demand via regenerate().
 */
class PackingCode
{
  const LIFETIME_SECONDS = 604800; // 7 days
  const FILE = '@backend/runtime/packing_code.json';

  /**
   * @return array{code: string, expires_at: int}
   */
  public static function current()
  {
    return self::withLockedFile(function ($handle) {
      $data = json_decode((string)stream_get_contents($handle), true);
      if (
        is_array($data)
        && isset($data['code'], $data['expires_at'])
        && preg_match('/^\d{4}$/', (string)$data['code'])
        && (int)$data['expires_at'] > time()
      ) {
        return ['code' => (string)$data['code'], 'expires_at' => (int)$data['expires_at']];
      }
      return self::writeFresh($handle);
    });
  }

  /**
   * Replaces the current code with a new one, invalidating the old code.
   * @return array{code: string, expires_at: int}
   */
  public static function regenerate()
  {
    return self::withLockedFile(function ($handle) {
      $old = json_decode((string)stream_get_contents($handle), true);
      $old_code = is_array($old) && isset($old['code']) ? (string)$old['code'] : null;
      return self::writeFresh($handle, $old_code);
    });
  }

  public static function matches($code)
  {
    return is_string($code) && $code !== '' && hash_equals(self::current()['code'], $code);
  }

  private static function withLockedFile(callable $fn)
  {
    $path = Yii::getAlias(self::FILE);
    $handle = fopen($path, 'c+');
    if ($handle === false) {
      throw new \RuntimeException('Cannot open packing code file');
    }
    try {
      // Exclusive lock so two requests at expiry don't write different codes.
      flock($handle, LOCK_EX);
      return $fn($handle);
    } finally {
      flock($handle, LOCK_UN);
      fclose($handle);
    }
  }

  private static function writeFresh($handle, $avoid_code = null)
  {
    do {
      $code = str_pad((string)random_int(0, 9999), 4, '0', STR_PAD_LEFT);
    } while ($code === $avoid_code);

    $fresh = ['code' => $code, 'expires_at' => time() + self::LIFETIME_SECONDS];
    ftruncate($handle, 0);
    rewind($handle);
    fwrite($handle, json_encode($fresh));
    fflush($handle);
    return $fresh;
  }
}
