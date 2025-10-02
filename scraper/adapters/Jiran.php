<?php
declare(strict_types=1);

namespace Scraper\Adapters;

use PDO;
use function Scraper\save_raw;

final class Jiran {
  public static function run(PDO $pdo): array {
    $items = [
      ['url'=>'https://www.jiranegypt.com/','item_type'=>'developer','payload'=>['title'=>'Jiran Developer Placeholder','area'=>'New Capital']],
    ];
    foreach($items as $it){
      save_raw($pdo, 'jiran', $it['url'], $it['item_type'], $it['payload']);
    }
    return ['source'=>'jiran','count'=>count($items)];
  }
}
