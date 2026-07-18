#!/bin/bash
# LocalStack S3 bootstrap — runs once when LocalStack signals 'ready'
set -euo pipefail

BUCKET="${AWS_S3_BUCKET:-media-api-bucket}"
REGION="${AWS_DEFAULT_REGION:-us-east-1}"

echo "[init] Creating S3 bucket: ${BUCKET} in region ${REGION}"
awslocal s3 mb "s3://${BUCKET}" --region "${REGION}"
echo "[init] Bucket '${BUCKET}' ready."
