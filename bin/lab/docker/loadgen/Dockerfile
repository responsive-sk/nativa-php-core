ARG OHA_IMAGE=php:8.5.12-cli-bookworm

FROM ${OHA_IMAGE}
ARG OHA_VERSION=1.17.0

ENV DEBIAN_FRONTEND=noninteractive

RUN apt-get update \
    && apt-get install -y --no-install-recommends curl ca-certificates procps \
    && rm -rf /var/lib/apt/lists/* \
    && curl -fsSL -o /usr/local/bin/oha \
        "https://github.com/hatoo/oha/releases/download/v${OHA_VERSION}/oha-linux-amd64" \
    && chmod 755 /usr/local/bin/oha \
    && oha --version

COPY bin/lab/bench /opt/bench
WORKDIR /opt/bench
CMD ["sleep", "infinity"]
