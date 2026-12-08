# Shared IAM for ECS task execution role
resource "aws_iam_role" "execution_role" {
  name                 = "execution_role.${local.environment}"
  permissions_boundary = data.aws_iam_policy.default_boundary.arn
  assume_role_policy   = data.aws_iam_policy_document.execution_role_assume_policy.json
  tags                 = var.default_tags
}

resource "aws_iam_role_policy" "execution_role" {
  policy = data.aws_iam_policy_document.execution_role.json
  role   = aws_iam_role.execution_role.id
}

resource "aws_iam_role_policy" "execution_role_secrets" {
  policy = data.aws_iam_policy_document.execution_role_secrets.json
  role   = aws_iam_role.execution_role.id
}

# Shared IAM for ECS task for DB accessible execution role
resource "aws_iam_role" "execution_role_db" {
  name                 = "execution_role_db.${local.environment}"
  permissions_boundary = data.aws_iam_policy.default_boundary.arn
  assume_role_policy   = data.aws_iam_policy_document.execution_role_assume_policy.json
  tags                 = var.default_tags
}

resource "aws_iam_role_policy" "execution_role_db" {
  policy = data.aws_iam_policy_document.execution_role.json
  role   = aws_iam_role.execution_role_db.id
}

resource "aws_iam_role_policy" "execution_role_db_secrets" {
  policy = data.aws_iam_policy_document.execution_role_secrets.json
  role   = aws_iam_role.execution_role_db.id
}

resource "aws_iam_role_policy" "execution_role_db_secrets_db" {
  policy = data.aws_iam_policy_document.execution_role_secrets_db.json
  role   = aws_iam_role.execution_role_db.id
}

# Assume role policy
data "aws_iam_policy_document" "execution_role_assume_policy" {
  statement {
    effect  = "Allow"
    actions = ["sts:AssumeRole"]

    principals {
      identifiers = ["ecs-tasks.amazonaws.com"]
      type        = "Service"
    }
  }
}

data "aws_iam_policy_document" "execution_role" {
  statement {
    sid       = "AllowECRTokenAccess"
    effect    = "Allow"
    resources = ["*"]
    actions   = ["ecr:GetAuthorizationToken"]
  }

  statement {
    sid    = "AllowECRAccess"
    effect = "Allow"
    resources = [
      data.aws_ecr_repository.images["api"].arn,
      data.aws_ecr_repository.images["api-webserver"].arn,
      data.aws_ecr_repository.images["api-devtools"].arn,
      data.aws_ecr_repository.images["client"].arn,
      data.aws_ecr_repository.images["client-devtools"].arn,
      data.aws_ecr_repository.images["client-webserver"].arn,
      data.aws_ecr_repository.images["sync"].arn,
      data.aws_ecr_repository.images["htmltopdf"].arn,
      data.aws_ecr_repository.images["mock-sirius"].arn,
      data.aws_ecr_repository.images["dr-backup"].arn,
      data.aws_ecr_repository.images["file-scanner"].arn,
      data.aws_ecr_repository.images["test"].arn,
    ]
    actions = [
      "ecr:BatchCheckLayerAvailability",
      "ecr:GetDownloadUrlForLayer",
      "ecr:BatchGetImage",
      "ecr:GetAuthorizationToken",
      "ecr:BatchGetImage",
      "ecr:DescribeRepositories",
    ]
  }

  statement {
    sid    = "AllowLogsAccess"
    effect = "Allow"
    #trivy:ignore:avd-aws-0057 - Required for execution role to function
    resources = ["arn:aws:logs:*:*:*"]
    actions = [
      "logs:CreateLogStream",
      "logs:GetLogEvents",
      "logs:PutLogEvents"
    ]
  }

  statement {
    sid    = "AllowSSMAccess"
    effect = "Allow"
    #trivy:ignore:avd-aws-0057 - Required for execution role to function
    resources = ["arn:aws:ssm:*:*:*"]
    actions = [
      "ssm:GetParameters"
    ]
  }

  statement {
    effect  = "Allow"
    actions = ["kms:Decrypt"]
    resources = [
      data.aws_kms_alias.secretmanager.target_key_arn,
    ]
  }

  statement {
    effect  = "Allow"
    actions = ["kms:GenerateDataKey*"]
    resources = [
      data.aws_kms_alias.cloudwatch_application_logs_encryption.target_key_arn,
    ]
  }
}

locals {
  execution_role_secrets_resources = [
    data.aws_secretsmanager_secret.public_jwt_key_base64.arn,
    data.aws_secretsmanager_secret.private_jwt_key_base64.arn,
    data.aws_secretsmanager_secret.front_notify_api_key.arn,
    data.aws_secretsmanager_secret.front_frontend_secret.arn,
    data.aws_secretsmanager_secret.front_api_client_secret.arn,
    data.aws_secretsmanager_secret.admin_frontend_secret.arn,
    data.aws_secretsmanager_secret.admin_api_client_secret.arn,
    data.aws_secretsmanager_secret.validation_key_pepper.arn,
  ]
  execution_role_secrets_resources_pre = concat(
    local.execution_role_secrets_resources,
    [var.account.environment.name == "preproduction" ? data.aws_secretsmanager_secret.anonymise-default-pw[0].arn : ""]
  )
}

data "aws_iam_policy_document" "execution_role_secrets" {
  statement {
    sid       = "AllowSecretsAccess"
    effect    = "Allow"
    resources = var.account.environment.name == "preproduction" ? local.execution_role_secrets_resources_pre : local.execution_role_secrets_resources
    actions   = ["secretsmanager:GetSecretValue"]
  }

  statement {
    sid    = "DecryptSecretKMS"
    effect = "Allow"
    actions = [
      "kms:Decrypt"
    ]
    resources = [
      data.aws_kms_alias.cloudwatch_application_secret_encryption.target_key_arn
    ]
  }
}

data "aws_iam_policy_document" "execution_role_secrets_db" {
  statement {
    sid    = "AllowSecretsAccess"
    effect = "Allow"
    resources = [
      data.aws_secretsmanager_secret.database_password.arn,
      data.aws_secretsmanager_secret.api_secret.arn,
      data.aws_secretsmanager_secret.custom_sql_db_password.arn,
      data.aws_secretsmanager_secret.application_db_password.arn
    ]
    actions = ["secretsmanager:GetSecretValue"]
  }

  statement {
    sid    = "DecryptSecretKMS"
    effect = "Allow"
    actions = [
      "kms:Decrypt"
    ]
    resources = [
      data.aws_kms_alias.cloudwatch_application_secret_encryption.target_key_arn
    ]
  }
}
