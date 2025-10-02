<?php
declare(strict_types=1);

namespace Scraper\Adapters;

use PDO;
use function Scraper\save_raw;

final class Aqarmap {
  public static function run(PDO $pdo): array {
    $items = [
      ['url'=>'https://aqarmap.com.eg/ar/compounds/','item_type'=>'compound','payload'=>['title'=>'Aqarmap Compound Placeholder','developer'=>'Sample Dev']],
    ];
    foreach($items as $it){
      save_raw($pdo, 'aqarmap', $it['url'], $it['item_type'], $it['payload']);
    }
    return ['source'=>'aqarmap','count'=>count($items)];
  }
}
