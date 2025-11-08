# Apache + PHP image
FROM php:8.2-apache

# Enable Apache modules we need
RUN a2enmod rewrite

# Set working directory
WORKDIR /var/www/html

# Copy app files
COPY . /var/www/html

# Permissions: make users.json writable by Apache (www-data)
RUN touch /var/www/html/users.json &&         chown -R www-data:www-data /var/www/html &&         chmod 664 /var/www/html/users.json

# Expose port (Render will map its own port)
EXPOSE 80

# Apache runs in the foreground by default
