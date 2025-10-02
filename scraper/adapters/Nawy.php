<?php
declare(strict_types=1);

namespace Scraper\Adapters;

use PDO;
use function Scraper\save_raw;

final class Nawy {
  public static function run(PDO $pdo): array {
    // مبدئيًا — Placeholder: سجّل عنصرًا بسيطًا (يمكن استبداله لاحقًا بـ DOM parsing)
    $items = [
      ['url'=>'https://www.nawy.com/','item_type'=>'developer','payload'=>['title'=>'Nawy Developer Placeholder','area'=>'Cairo']],
    ];
    foreach($items as $it){
      save_raw($pdo, 'nawy', $it['url'], $it['item_type'], $it['payload']);
    }
    return ['source'=>'nawy','count'=>count($items)];
  }
}
