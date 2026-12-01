FROM php:8.3-cli

# pdo_mysql is the only extension not bundled in the official image (mbstring and json are built in).
RUN docker-php-ext-install pdo_mysql

WORKDIR /app
COPY . /app

# Strip Windows line endings in case the script was checked out with CRLF.
RUN sed -i 's/\r$//' /app/docker-entrypoint.sh && chmod +x /app/docker-entrypoint.sh

# The built-in server handles one request at a time unless workers are set (Linux only).
ENV PHP_CLI_SERVER_WORKERS=4

CMD ["/app/docker-entrypoint.sh"]
