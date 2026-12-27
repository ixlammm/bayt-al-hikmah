FROM oven/bun:1-alpine

RUN apk add --no-cache ca-certificates tor unzip tzdata

WORKDIR /app

COPY package.json tsconfig.json ./
COPY src ./src

ENV IPGUARD_HOST=0.0.0.0 \
	IPGUARD_PORT=8100 \
	IPGUARD_DB=/data/ipguard.sqlite \
	IPGUARD_DATA_DIR=/data

EXPOSE 8100

CMD ["bun", "run", "src/cli.ts", "serve"]
