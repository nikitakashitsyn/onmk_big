FROM mysql:8.0

RUN microdnf install -y unzip \
    && microdnf clean all \
    && rm -rf /var/cache/yum
