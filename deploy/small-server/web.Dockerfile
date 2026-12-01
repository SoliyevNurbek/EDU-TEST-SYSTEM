# SPA + reverse proxy in one small image: Caddy serves the built frontend and
# forwards /api, /sanctum and /up to the Laravel container. Build context: repo root.

FROM node:22-alpine AS build
WORKDIR /app
COPY frontend/package.json frontend/package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY frontend/ ./
# Same origin as the API: requests go to /api/v1 and /sanctum on this domain.
ENV VITE_API_BASE_URL="" \
    VITE_APP_NAME="EDU Test" \
    VITE_APP_ENV=production
RUN npm run build

FROM caddy:2.8.4-alpine
COPY deploy/small-server/Caddyfile /etc/caddy/Caddyfile
COPY --from=build /app/dist /srv
