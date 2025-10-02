<?php
declare(strict_types=1);

final class Integrations {
  public static function getCfg(PDO $pdo, int $uid, string $name): array {
    $st=$pdo->prepare("SELECT config_json FROM connectors WHERE user_id=:u AND name=:n LIMIT 1");
    $st->execute([':u'=>$uid, ':n'=>$name]);
    $r=$st->fetch(PDO::FETCH_ASSOC);
    $j=$r? json_decode($r['config_json']??'[]', true) : [];
    return is_array($j)? $j : [];
  }
  public static function isMetaReady(PDO $pdo, int $uid): bool {
    $c=self::getCfg($pdo,$uid,'meta');
    return !empty($c['page_id']) && !empty($c['page_access_token']) && !empty($c['verify_token']) && !empty($c['graph_version']);
  }
  public static function metaMissing(PDO $pdo, int $uid): bool {
    return empty(self::getCfg($pdo,$uid,'meta'));
  }
  public static function isWhatsAppMetaReady(PDO $pdo, int $uid): bool {
    $c=self::getCfg($pdo,$uid,'whatsapp_meta');
    return !empty($c['phone_number_id']) && !empty($c['access_token']) && !empty($c['verify_token']);
  }
  public static function waMetaMissing(PDO $pdo, int $uid): bool {
    return empty(self::getCfg($pdo,$uid,'whatsapp_meta'));
  }
}
