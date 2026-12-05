<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Firebase Cloud Messaging (push-уведомления)
    |--------------------------------------------------------------------------
    |
    | project_id - ID проекта Firebase; credentials - путь к JSON
    | сервис-аккаунта (ключ создаётся в консоли Firebase: Project
    | settings -> Service accounts -> Generate new private key).
    | Файл ключа хранить вне git (storage/app/firebase/), путь
    | задаётся относительно корня проекта или абсолютный.
    | Пока project_id/credentials не заданы, FcmService тихо ничего
    | не отправляет (push просто выключен, realtime работает).
    |
    */

    'project_id' => env('FIREBASE_PROJECT_ID'),

    'credentials' => env('FIREBASE_CREDENTIALS', storage_path('app/firebase/service-account.json')),
];
