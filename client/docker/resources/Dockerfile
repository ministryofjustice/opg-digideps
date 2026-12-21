FROM node:26.15.1-alpine3.25@sha256:5f34ae846dc28d3666d2929d94301a3cf79ca946c36f467525ee869dfb171e33 AS node-base

# TODO Remove as temporary workaround until Alpine ships the patched package
RUN apk update && apk add --upgrade "zlib==1.4-r0"

WORKDIR /app
COPY client/resources/package.json .
COPY client/resources/package-lock.json .
COPY client/resources/deps-builder.js .
COPY client/resources/.npmrc .
COPY client/resources/assets assets

# Install NPM dependencies
RUN npm ci --ignore-scripts
RUN npm audit --production

FROM node-base AS testing
# hadolint ignore=DL3016
RUN npm ci --include=dev

FROM node-base AS build

RUN npm ci --ignore-scripts
RUN npm audit --production
RUN NODE_ENV=production npm run build
