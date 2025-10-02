<?php
declare(strict_types=1);

final class Helpers {
  public static function e(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
  }

  public static function json(array $a): void {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($a, JSON_UNESCAPED_UNICODE);
  }

  public static function redirect(string $url): void {
    header('Location: '.$url);
    exit;
  }
}
