# Stage 1: Build the Vue 3 Frontend
FROM node:20-alpine AS frontend-builder
WORKDIR /app
COPY frontend/package*.json ./
RUN npm ci
COPY frontend/ ./
RUN npm run build

# Stage 2: Serve Backend & Frontend via Apache + PHP
FROM php:8.4-apache
WORKDIR /var/www/html

# Install dependency packages and PHP extensions (zip is required for backups)
RUN apt-get update && apt-get install -y \
    libzip-dev \
    zip \
    && docker-php-ext-install zip \
    && rm -rf /var/lib/apt/lists/*

# Enable Apache modules (rewrite & headers)
RUN a2enmod rewrite headers

# Copy built frontend assets
COPY --from=frontend-builder /app/dist/ ./

# Copy backend files
COPY backend/ ./backend/

# Configure Apache to block access to the data folder
RUN echo '<Directory "/var/www/html/data">\n\
    Require all denied\n\
</Directory>' >> /etc/apache2/apache2.conf

# Set permissions for the Apache user
RUN chown -R www-data:www-data /var/www/html

# Port exposure
EXPOSE 80

# The data folder will be mounted as a persistent volume in Coolify
VOLUME /var/www/html/data
