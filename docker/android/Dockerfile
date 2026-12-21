# Android build of the cashpoint app (scripts/package-cashpoint.ps1): JDK + Android SDK command line tools.
# Gradle installs the build tools the Android Gradle plugin needs on the first build (licenses accepted here).
FROM eclipse-temurin:21-jdk

ENV ANDROID_HOME=/opt/android-sdk
ENV PATH="${PATH}:/opt/android-sdk/cmdline-tools/latest/bin"

RUN apt-get update \
    && apt-get install -y --no-install-recommends curl unzip \
    && rm -rf /var/lib/apt/lists/*

# the newest command line tools listed in Google's repository
RUN set -eu; \
    zip=$(curl -fsSL https://dl.google.com/android/repository/repository2-3.xml \
        | grep -o 'commandlinetools-linux-[0-9]*_latest.zip' | sort -t- -k3 -n | tail -1); \
    curl -fsSL -o /tmp/tools.zip "https://dl.google.com/android/repository/$zip"; \
    mkdir -p "$ANDROID_HOME/cmdline-tools"; \
    unzip -q /tmp/tools.zip -d /tmp/tools; \
    mv /tmp/tools/cmdline-tools "$ANDROID_HOME/cmdline-tools/latest"; \
    rm -rf /tmp/tools /tmp/tools.zip; \
    yes | sdkmanager --licenses > /dev/null; \
    sdkmanager --install "platform-tools" "platforms;android-37" > /dev/null

WORKDIR /android
