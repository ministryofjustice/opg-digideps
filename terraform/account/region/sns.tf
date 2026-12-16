data "aws_iam_role" "sns_success_feedback" {
  name = "SNSSuccessFeedback"
}

data "aws_iam_role" "sns_failure_feedback" {
  name = "SNSFailureFeedback"
}

resource "aws_sns_topic" "alerts" {
  name              = "alerts"
  kms_master_key_id = module.sns_kms.eu_west_1_target_key_arn

  # Lambda delivery logging
  lambda_failure_feedback_role_arn    = data.aws_iam_role.sns_failure_feedback.arn
  lambda_success_feedback_role_arn    = data.aws_iam_role.sns_success_feedback.arn
  lambda_success_feedback_sample_rate = 100

  # HTTPS delivery logging (PagerDuty)
  http_failure_feedback_role_arn    = data.aws_iam_role.sns_failure_feedback.arn
  http_success_feedback_role_arn    = data.aws_iam_role.sns_success_feedback.arn
  http_success_feedback_sample_rate = 100

  tags = merge(
    var.default_tags,
    { Name = "alerts-${var.account.name}" },
  )
}

data "aws_sns_topic" "custom_cloudwatch_alarms" {
  name = "custom_cloudwatch_alarms"
}

data "aws_sns_topic" "extended_support_alarms" {
  name = "extended-support-sns-topic"
}

#trivy:ignore:avd-aws-0095 - Can't do cross region SNS encryption
resource "aws_sns_topic" "availability-alert" {
  provider     = aws.global
  name         = "availability-alert-${local.current_main_region}"
  display_name = "${var.default_tags["application"]} ${var.default_tags["environment-name"]} Availability Alert"
  tags = merge(
    var.default_tags,
    { Name = "availability-alert-${var.account.name}-${local.current_main_region}" },
  )
}

resource "aws_sns_topic_subscription" "subscription" {
  endpoint  = aws_lambda_function.monitor_notify_lambda.arn
  protocol  = "lambda"
  topic_arn = aws_sns_topic.alerts.arn
}

resource "aws_sns_topic_subscription" "subscription_availability" {
  provider = aws.global

  endpoint  = aws_lambda_function.monitor_notify_lambda.arn
  protocol  = "lambda"
  topic_arn = aws_sns_topic.availability-alert.arn
}

resource "aws_sns_topic_subscription" "custom_cloudwatch_alarms" {
  endpoint  = aws_lambda_function.monitor_notify_lambda.arn
  protocol  = "lambda"
  topic_arn = data.aws_sns_topic.custom_cloudwatch_alarms.arn
}

data "aws_sns_topic" "guardduty_findings" {
  name = "guardduty-findings"
}

resource "aws_sns_topic_subscription" "guardduty_findings" {
  endpoint  = aws_lambda_function.monitor_notify_lambda.arn
  protocol  = "lambda"
  topic_arn = data.aws_sns_topic.guardduty_findings.arn

  depends_on = [aws_lambda_permission.sns_guardduty_findings]
}

data "aws_sns_topic" "cis_aws_foundations_standard" {
  count = var.account.name == "production" ? 1 : 0
  name  = "cis_aws_foundations_standard"
}

resource "aws_sns_topic_subscription" "cis_aws_foundations_standard_lambda" {
  count     = var.account.name == "production" ? 1 : 0
  topic_arn = data.aws_sns_topic.cis_aws_foundations_standard[0].arn
  protocol  = "lambda"
  endpoint  = aws_lambda_function.monitor_notify_lambda.arn

  depends_on = [aws_lambda_permission.sns_cis_aws_foundations_standard]

  filter_policy = jsonencode({
    AlarmName = [{
      "anything-but" = [
        "CIS-3.1-UnauthorizedAPICalls",
        "CIS-3.1-UnauthorisedAPICalls"
      ]
    }]
  })
  filter_policy_scope = "MessageBody"
}
