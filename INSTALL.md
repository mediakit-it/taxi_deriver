# Установка коробки «Диспетчерская такси» (прод)

## Требования

- PHP 8.3+ (расширения: mbstring, openssl, pdo_mysql, curl, fileinfo, bcmath)
- MySQL 8 (или MariaDB 10.6+)
- Composer 2
- Веб-сервер (nginx/Apache), документ-рут — папка `public/`
- Домен с HTTPS (приложения и Pusher требуют TLS)
- Cron для планировщика Laravel

## Внешние ключи (завести до установки)

| Сервис | Зачем | Где брать |
|---|---|---|
| Pusher | Realtime: заказы, геолокация, чат | pusher.com → Channels → Create app (кластер eu) |
| Yandex Maps | Геокодинг, подсказки адресов, карты в приложениях | developer.tech.yandex.ru — три ключа: Geocoder, Suggest, JavaScript API |
| SMTP | Коды подтверждения email при регистрации | Почта вашего домена |
| Firebase | Push-уведомления в приложения | console.firebase.google.com — проект + сервис-аккаунт (см. ниже) |
| Telegram | Уведомления диспетчерской о заказах (необязательно) | @BotFather + ID чата диспетчерской |

Firebase подробнее: создать проект → добавить Android/iOS приложения
службы → Project settings → Service accounts → Generate new private
key. Скачанный JSON положить на сервер в
`storage/app/firebase/service-account.json` (файл включён в .gitignore,
в репозиторий его класть нельзя), ID проекта — в `FIREBASE_PROJECT_ID`.

## Шаги установки

```bash
git clone <репозиторий> taxi && cd taxi
composer install --no-dev --optimize-autoloader
cp .env.production.example .env
# заполнить .env: домен, БД, все ключи, ADMIN_EMAIL/ADMIN_PASSWORD
php artisan key:generate
php artisan migrate --force
php artisan db:seed --class=ProductionSeeder
php artisan storage:link
php artisan config:cache
php artisan route:cache
```

ProductionSeeder создаёт суперадмина из `ADMIN_EMAIL`/`ADMIN_PASSWORD`
и базовые тарифы. Аккаунта с паролем по умолчанию в коробке нет:
без заданных переменных сидер остановится с ошибкой.

Cron (обязателен: сторож ответов водителей и чистка геопозиций
работают по расписанию):

```cron
* * * * * cd /path/to/taxi && php artisan schedule:run >> /dev/null 2>&1
```

Права: веб-серверу нужна запись в `storage/` и `bootstrap/cache/`.

## Первичная настройка (админка, под суперадмином)

1. Настройки → брендинг: название службы, город, логотип, цвета,
   телефоны, юр. документы, зона обслуживания (центр и радиус города).
2. Тарифы: выставить цены классов (город / за город).
3. Настройки → комиссия службы по умолчанию, %; индивидуальный
   процент — в карточке каждого водителя.
4. Пароль привязки авто (настройки) — по нему водительские устройства
   привязываются к автомобилям.
5. Создать диспетчеров (роль «Диспетчер») и водителей, завести
   автомобили.
6. Проверить сценарий целиком: заказ из клиентского приложения →
   назначение → поездка → завершение → суммы в «Отчётах».

## Обновление

```bash
git pull
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan config:cache && php artisan route:cache && php artisan view:clear
```

## Бэкапы

Ежедневно: дамп MySQL + папка `storage/app` (брендинг, документы,
Firebase-ключ). Без бэкапа БД восстановить заказы и настройки нельзя.
