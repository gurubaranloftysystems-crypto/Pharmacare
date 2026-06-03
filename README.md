# PharmaCare ERP

## Setup after cloning

1. Install dependencies
   composer install

2. Copy environment file and fill in your DB credentials
   copy .env.example .env

3. Edit .env — set your database name, password, app URL

4. Run migrations
   php scripts/migrate.php

5. Run seeders (optional)
   php scripts/seed.php

6. Point XAMPP to /public as document root