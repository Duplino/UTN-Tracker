<?php

declare(strict_types=1);

// Genera el par de claves VAPID para las notificaciones push (ver
// src/Notifications/PushSender.php). Se corre UNA sola vez y las claves van al .env:
//
//   docker compose exec app php bin/vapid-keys.php
//
// Si después se cambian, los dispositivos que ya activaron push dejan de recibir
// avisos hasta que la persona lo vuelva a activar en Configuración > Notificaciones.

require __DIR__ . '/../vendor/autoload.php';

use Minishlink\WebPush\VAPID;

$keys = VAPID::createVapidKeys();
echo "VAPID_PUBLIC_KEY={$keys['publicKey']}\n";
echo "VAPID_PRIVATE_KEY={$keys['privateKey']}\n";
echo "VAPID_SUBJECT=mailto:notificaciones@utntracker.com.ar\n";
