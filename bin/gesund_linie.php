<?php
/* Angaben fuer den Healthcheck (bin/healthcheck, gesund.php). */
return array(
    'name' => 'Anker SOLIX',
    'bibliothek' => 'html/ak_lib.php',
    'lage' => 'ak_gesund_lage',
    'takt' => array('cron.01min'),
    'konfig' => array('ankersolix.json' => '.backup.ankersolix.json', 'zugang.json' => '.backup.zugang.json'),
);
