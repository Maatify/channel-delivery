# One "host" with nginx, the service and nftables, to prove the operating-system boundary
# docs/how-to/reverse-proxy.md requires: only the nginx worker user may connect to the backend port.
ARG BASE_IMAGE
FROM ${BASE_IMAGE}
RUN apt-get update \
 && apt-get install --no-install-recommends -y nginx nftables \
 && rm -rf /var/lib/apt/lists/* \
 && useradd --system --no-create-home --shell /usr/sbin/nologin svc \
 && useradd --system --no-create-home --shell /usr/sbin/nologin localuser
