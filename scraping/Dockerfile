FROM golang:1.27-alpine AS build

WORKDIR /src
COPY go.mod go.sum ./
RUN go mod download

COPY . .
RUN CGO_ENABLED=0 GOOS=linux go build -trimpath -ldflags="-s -w" -o /tgscraperd ./cmd/tgscraperd

FROM alpine:3.22

RUN apk add --no-cache ca-certificates \
	&& addgroup -S scraper \
	&& adduser -S -G scraper scraper

COPY --from=build /tgscraperd /usr/local/bin/tgscraperd

USER scraper
EXPOSE 8090

ENTRYPOINT ["/usr/local/bin/tgscraperd"]
