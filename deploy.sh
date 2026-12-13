#!/bin/bash
set -euo pipefail

PHP="/opt/cpanel/ea-php83/root/usr/bin/php"
BRANCH="dev"
FIRST_DEPLOY=false

echo "🚀 Deployment started..."

# Pull the latest code from Git
git pull origin "$BRANCH"
echo "✅ Git pull done"

# Download composer.phar if it isn't here yet
if [ ! -f composer.phar ]; then
    curl -fsSL https://getcomposer.org/installer | "$PHP"
    echo "✅ Composer downloaded"
fi

# Run composer install before artisan down - if the new code doesn't
# match the old vendor/ folder, artisan down itself will crash, and
# the next deploy attempt will get stuck at this same spot (deadlock).
"$PHP" composer.phar install --no-dev --optimize-autoloader
echo "✅ Composer done"

# Write KEY="value" into .env (replaces the existing line, or appends it)
set_env() {
    local key="$1"
    local value="$2"
    value="${value//\\/\\\\}"
    value="${value//\"/\\\"}"
    local line="${key}=\"${value}\""

    if grep -q "^${key}=" .env; then
        local escaped="${line//\\/\\\\}"
        escaped="${escaped//&/\\&}"
        escaped="${escaped//|/\\|}"
        sed -i "s|^${key}=.*|${escaped}|" .env
    else
        echo "$line" >> .env
    fi
}

# Create .env on the first deploy and fill in the database settings.
# If the script stops halfway (empty input, Ctrl+C, no terminal), the
# trap deletes the half-made .env so the next run asks again instead of
# skipping this block with a broken .env.
if [ ! -f .env ]; then
    trap 'rm -f .env' EXIT
    cp .env.example .env

    DEFAULT_APP_URL="https://$(basename "$PWD")"
    read -r -p "APP_URL [$DEFAULT_APP_URL]: " APP_URL
    APP_URL="${APP_URL:-$DEFAULT_APP_URL}"
    read -r -p "DB_DATABASE: " DB_DATABASE
    read -r -p "DB_USERNAME [nextfusi_mirza]: " DB_USERNAME
    DB_USERNAME="${DB_USERNAME:-nextfusi_mirza}"
    read -r -s -p "DB_PASSWORD: " DB_PASSWORD
    echo

    if [ -z "$DB_DATABASE" ]; then
        echo "❌ DB_DATABASE is required"
        exit 1
    fi

    set_env APP_ENV "production"
    set_env APP_DEBUG "false"
    set_env APP_URL "$APP_URL"
    set_env DB_DATABASE "$DB_DATABASE"
    set_env DB_USERNAME "$DB_USERNAME"
    set_env DB_PASSWORD "$DB_PASSWORD"

    # The hosted server is the central server: the phone app and the booth
    # PCs talk to it. Booth PCs need this same TOLL_SYNC_TOKEN in their own
    # .env to push tickets and pull master data. Made only here: changing it
    # later stops every booth from syncing until its .env is updated too.
    set_env TOLL_MODE "central"
    set_env TOLL_SYNC_TOKEN "$("$PHP" -r 'echo bin2hex(random_bytes(32));')"

    "$PHP" artisan key:generate --force
    trap - EXIT
    FIRST_DEPLOY=true
    echo "✅ .env created"
fi

# Send every request to public/ when the domain points at the project root
if [ ! -f .htaccess ]; then
    cat > .htaccess <<'EOF'
<IfModule mod_rewrite.c>
    RewriteEngine On
    RewriteCond %{REQUEST_URI} !^/public/
    RewriteRule ^(.*)$ public/$1 [L,QSA]
</IfModule>
EOF
    echo "✅ .htaccess created"
fi

# Link public/storage so files on the public disk can be served
if [ ! -L public/storage ]; then
    "$PHP" artisan storage:link
    echo "✅ Storage linked"
fi

"$PHP" artisan down
echo "✅ Maintenance mode ON"

# Migrate. Roles and permissions are installed by migrations, so a new
# permission reaches the server here without seeding.
"$PHP" artisan migrate --force
echo "✅ Migration done"

# Seed only on the first deploy. The seeders write the booth, the three
# shifts and the official toll chart with updateOrCreate, so running them
# again would undo what the admin changed in the panel (booth name, shift
# times) and add the chart rate back over a changed toll rate. If the first
# deploy stopped before this line, run: php artisan db:seed --force
if [ "$FIRST_DEPLOY" = true ]; then
    "$PHP" artisan db:seed --force
    echo "✅ Database seeded"
fi

"$PHP" artisan permission:cache-reset
echo "✅ Permission cache reset"

# Cache clear
"$PHP" artisan optimize:clear
"$PHP" artisan filament:optimize-clear
echo "✅ Cache cleared"

# Cache rebuild
"$PHP" artisan optimize
"$PHP" artisan filament:optimize
echo "✅ Cache rebuilt"

# Force the queue worker to load the new code
"$PHP" artisan queue:restart
echo "✅ Queue restarted"

"$PHP" artisan up
echo "✅ Maintenance mode OFF"

# A production install has no user accounts, so make the Super Admin now.
# This runs after "up" so a typo here never leaves the site in maintenance
# mode; the command can simply be run again.
if [ "$FIRST_DEPLOY" = true ]; then
    echo "👤 Create the Super Admin account:"
    if "$PHP" artisan toll:create-admin; then
        echo "✅ Super Admin created. Log in to /admin with that mobile number and login PIN."
    else
        echo "⚠️  Super Admin not created. Run: $PHP artisan toll:create-admin"
    fi
    echo "⚠️  Booth PCs need TOLL_SYNC_TOKEN from this server's .env in their own .env."
fi

echo "🎉 Deployment finished!"
