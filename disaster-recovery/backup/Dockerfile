FROM python:3.15.3-alpine3.25@sha256:13776e2caf0d34b5e76aedb7cec8682d4912b694e2cfda15ec7391124c1d211b

# TODO Remove as temporary workaround until Alpine ships the patched package
RUN apk update && apk upgrade && apk add --no-cache "zlib=1.4-r0" "sqlite-libs>=3.54.1-r1" "busybox>=1.38.0-r12" "busybox-binsh>=1.38.0-r12"

COPY --from=ghcr.io/astral-sh/uv@sha256:32a7bb39b496babbd997b0a39a4d66c126bdaf5661b302bf6f06abda8deca6ff /uv /uvx /bin/
COPY uv.lock .
COPY pyproject.toml .
RUN uv export --locked -o requirements.txt \
    && python -m pip install --no-cache-dir -r requirements.txt
RUN pip uninstall -y wheel setuptools
COPY ./cross_account_backup.py /cross_account_backup.py
RUN chmod 755 /cross_account_backup.py
# To delete after
RUN apk update && apk upgrade libuuid

CMD ["python3", "cross_account_backup.py"]
