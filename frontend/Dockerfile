# EDU Test frontend — static SPA served by nginx.
# VITE_* values are compiled into the bundle at build time (they are public):
#   docker build --build-arg VITE_API_BASE_URL=https://api.edutest.uz -t edu-test-frontend .
# In Coolify set them as "Build Variables".

FROM node:22-alpine AS build
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY . .
ARG VITE_API_BASE_URL=https://api.edutest.uz
ARG VITE_APP_NAME="EDU Test"
ARG VITE_APP_ENV=production
ENV VITE_API_BASE_URL=$VITE_API_BASE_URL \
    VITE_APP_NAME=$VITE_APP_NAME \
    VITE_APP_ENV=$VITE_APP_ENV
RUN npm run build

FROM nginx:1.27-alpine AS runtime
COPY nginx.conf /etc/nginx/conf.d/default.conf
COPY --from=build /app/dist /usr/share/nginx/html
EXPOSE 80
HEALTHCHECK --interval=30s --timeout=5s --retries=3 CMD wget -qO- http://127.0.0.1/healthz || exit 1
