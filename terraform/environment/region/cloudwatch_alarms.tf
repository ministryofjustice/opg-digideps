# Prerequisite SNS topic
data "aws_sns_topic" "alerts" {
  name = "alerts"
}

data "aws_sns_topic" "extended_support_alarms" {
  name = "extended-support-sns-topic"
}
# ========== External Outage Detected ==========

resource "aws_cloudwatch_log_metric_filter" "pingdom_health_checks" {
  name           = "PingdomHealthChecks.${local.environment}"
  log_group_name = aws_cloudwatch_log_group.opg_digi_deps.name

  pattern = "{($.service_name = \"frontend\") && ($.status = 200) && ($.request_uri = \"/health-check/pingdom\")}"

  metric_transformation {
    name          = "PingdomHealthChecks.${local.environment}"
    namespace     = "DigiDeps/Availability"
    value         = "1"
    default_value = "0"
  }
}

resource "aws_cloudwatch_metric_alarm" "pingdom_health_checks_missing" {
  alarm_name        = "${local.environment}-external-service-pings-failed"
  alarm_description = "No successful DigiDeps Pingdom health checks were recorded in 5 minutes. Check external availability and application logs."

  namespace   = aws_cloudwatch_log_metric_filter.pingdom_health_checks.metric_transformation[0].namespace
  metric_name = aws_cloudwatch_log_metric_filter.pingdom_health_checks.metric_transformation[0].name

  statistic = "Sum"
  period    = 300
  threshold = 1

  comparison_operator = "LessThanThreshold"

  evaluation_periods  = 1
  datapoints_to_alarm = 1

  treat_missing_data = "breaching"

  alarm_actions   = [data.aws_sns_topic.alerts.arn, data.aws_sns_topic.extended_support_alarms.arn]
  ok_actions      = var.account.environment.is_production == 1 ? [data.aws_sns_topic.alerts.arn] : []
  actions_enabled = var.account.environment.is_production == 1 ? true : false

  tags = var.default_tags
}

# ========== Log Error Alarms ==========

resource "aws_cloudwatch_log_metric_filter" "php_critical_errors" {
  name           = "CriticalPHPErrorFilter.${local.environment}"
  pattern        = "CRITICAL"
  log_group_name = aws_cloudwatch_log_group.opg_digi_deps.name

  metric_transformation {
    name          = "CriticalPHPErrors.${local.environment}"
    namespace     = "DigiDeps/Error"
    value         = "1"
    default_value = "0"
  }
}

resource "aws_cloudwatch_metric_alarm" "php_critical_errors" {
  alarm_name          = "${local.environment}-critical-php-errors"
  alarm_description   = "DigiDeps has logged critical PHP errors across 5 consecutive minutes. Check CloudWatch application logs."
  statistic           = "Sum"
  metric_name         = aws_cloudwatch_log_metric_filter.php_critical_errors.metric_transformation[0].name
  comparison_operator = "GreaterThanOrEqualToThreshold"
  datapoints_to_alarm = 5
  evaluation_periods  = 5
  threshold           = 1
  period              = 60
  namespace           = aws_cloudwatch_log_metric_filter.php_critical_errors.metric_transformation[0].namespace
  alarm_actions       = [data.aws_sns_topic.alerts.arn, data.aws_sns_topic.extended_support_alarms.arn]
  ok_actions          = var.account.environment.is_production == 1 ? [data.aws_sns_topic.alerts.arn] : []
  actions_enabled     = var.account.environment.alarms_active
  tags                = var.default_tags
}

resource "aws_cloudwatch_log_metric_filter" "php_errors" {
  name           = "PHPErrorFilter.${local.environment}"
  pattern        = "?\"[error]\" ?\"[crit]\" ?\"[alert]\" ?\"[emerg]\""
  log_group_name = aws_cloudwatch_log_group.opg_digi_deps.name

  metric_transformation {
    name          = "PHPErrors.${local.environment}"
    namespace     = "DigiDeps/Error"
    value         = "1"
    default_value = "0"
  }
}

resource "aws_cloudwatch_metric_alarm" "php_errors" {
  alarm_name          = "${local.environment}-php-errors"
  alarm_description   = "DigiDeps has logged PHP errors across 5 consecutive minutes. Check CloudWatch application logs."
  statistic           = "Sum"
  metric_name         = aws_cloudwatch_log_metric_filter.php_errors.metric_transformation[0].name
  comparison_operator = "GreaterThanOrEqualToThreshold"
  datapoints_to_alarm = 5
  evaluation_periods  = 5
  threshold           = 1
  period              = 60
  namespace           = aws_cloudwatch_log_metric_filter.php_errors.metric_transformation[0].namespace
  alarm_actions       = [data.aws_sns_topic.alerts.arn, data.aws_sns_topic.extended_support_alarms.arn]
  ok_actions          = var.account.environment.is_production == 1 ? [data.aws_sns_topic.alerts.arn] : []
  actions_enabled     = var.account.environment.alarms_active
  tags                = var.default_tags
}

# ========== Log response status alarms ==========

resource "aws_cloudwatch_log_metric_filter" "frontend_5xx_errors" {
  name           = "Frontend5XXErrors.${local.environment}"
  pattern        = "{($.service_name = \"frontend\") && ($.status = 5*) && ($.request_uri != \"/health-check/dependencies\")}"
  log_group_name = aws_cloudwatch_log_group.opg_digi_deps.name

  metric_transformation {
    name          = "Frontend5XXErrors.${local.environment}"
    namespace     = "DigiDeps/Error"
    value         = "1"
    default_value = "0"
  }
}

resource "aws_cloudwatch_metric_alarm" "frontend_5xx_errors" {
  alarm_name          = "${local.environment}-frontend-5xx-errors"
  alarm_description   = "DigiDeps frontend has logged HTTP 5XX errors across 5 consecutive minutes. Check frontend application logs."
  statistic           = "Sum"
  metric_name         = aws_cloudwatch_log_metric_filter.frontend_5xx_errors.metric_transformation[0].name
  comparison_operator = "GreaterThanOrEqualToThreshold"
  datapoints_to_alarm = 5
  evaluation_periods  = 5
  threshold           = 1
  period              = 60
  treat_missing_data  = "notBreaching"
  namespace           = aws_cloudwatch_log_metric_filter.frontend_5xx_errors.metric_transformation[0].namespace
  alarm_actions       = [data.aws_sns_topic.alerts.arn, data.aws_sns_topic.extended_support_alarms.arn]
  ok_actions          = var.account.environment.is_production == 1 ? [data.aws_sns_topic.alerts.arn] : []
  actions_enabled     = var.account.environment.alarms_active
  tags                = var.default_tags
}

resource "aws_cloudwatch_log_metric_filter" "admin_5xx_errors" {
  name           = "Admin5XXErrors.${local.environment}"
  pattern        = "{($.service_name = \"admin\") && ($.status = 5*) && ($.request_uri != \"/health-check/dependencies\")}"
  log_group_name = aws_cloudwatch_log_group.opg_digi_deps.name

  metric_transformation {
    name          = "Admin5XXErrors.${local.environment}"
    namespace     = "DigiDeps/Error"
    value         = "1"
    default_value = "0"
  }
}

resource "aws_cloudwatch_metric_alarm" "admin_5xx_errors" {
  alarm_name          = "${local.environment}-admin-5xx-errors"
  alarm_description   = "DigiDeps admin has logged HTTP 5XX errors across 5 consecutive minutes. Check admin application logs."
  statistic           = "Sum"
  metric_name         = aws_cloudwatch_log_metric_filter.admin_5xx_errors.metric_transformation[0].name
  comparison_operator = "GreaterThanOrEqualToThreshold"
  datapoints_to_alarm = 5
  evaluation_periods  = 5
  threshold           = 1
  period              = 60
  treat_missing_data  = "notBreaching"
  namespace           = aws_cloudwatch_log_metric_filter.admin_5xx_errors.metric_transformation[0].namespace
  alarm_actions       = [data.aws_sns_topic.alerts.arn, data.aws_sns_topic.extended_support_alarms.arn]
  ok_actions          = var.account.environment.is_production == 1 ? [data.aws_sns_topic.alerts.arn] : []
  actions_enabled     = var.account.environment.alarms_active
  tags                = var.default_tags
}

resource "aws_cloudwatch_log_metric_filter" "api_5xx_errors" {
  name           = "API5XXErrors.${local.environment}"
  pattern        = "{($.service_name = \"api\") && ($.status = 5*)}"
  log_group_name = aws_cloudwatch_log_group.opg_digi_deps.name

  metric_transformation {
    name          = "API5XXErrors.${local.environment}"
    namespace     = "DigiDeps/Error"
    value         = "1"
    default_value = "0"
  }
}

resource "aws_cloudwatch_metric_alarm" "api_5xx_errors" {
  alarm_name          = "${local.environment}-api-5xx-errors"
  alarm_description   = "DigiDeps API has logged HTTP 5XX errors across 5 consecutive minutes. Check API application logs."
  statistic           = "Sum"
  metric_name         = aws_cloudwatch_log_metric_filter.api_5xx_errors.metric_transformation[0].name
  comparison_operator = "GreaterThanOrEqualToThreshold"
  datapoints_to_alarm = 5
  evaluation_periods  = 5
  threshold           = 1
  period              = 60
  treat_missing_data  = "notBreaching"
  namespace           = aws_cloudwatch_log_metric_filter.api_5xx_errors.metric_transformation[0].namespace
  alarm_actions       = [data.aws_sns_topic.alerts.arn, data.aws_sns_topic.extended_support_alarms.arn]
  ok_actions          = var.account.environment.is_production == 1 ? [data.aws_sns_topic.alerts.arn] : []
  actions_enabled     = var.account.environment.alarms_active
  tags                = var.default_tags
}

# ========== Load balancer status response alarms ==========

resource "aws_cloudwatch_metric_alarm" "frontend_alb_5xx_errors" {
  alarm_name          = "${local.environment}-frontend-alb-5xx-errors"
  alarm_description   = "The DigiDeps frontend ALB has recorded elevated target 5XX errors. Check frontend ALB metrics and ECS task logs."
  actions_enabled     = var.account.environment.alarms_active
  alarm_actions       = [data.aws_sns_topic.alerts.arn, data.aws_sns_topic.extended_support_alarms.arn]
  ok_actions          = var.account.environment.is_production == 1 ? [data.aws_sns_topic.alerts.arn] : []
  comparison_operator = "GreaterThanThreshold"
  dimensions = {
    "LoadBalancer" = trimprefix(split(":", aws_lb.front.arn)[5], "loadbalancer/")
  }
  datapoints_to_alarm = 5
  evaluation_periods  = 5
  threshold           = 1
  period              = 60
  metric_name         = "HTTPCode_Target_5XX_Count"
  namespace           = "AWS/ApplicationELB"
  statistic           = "Sum"
  tags                = var.default_tags
  treat_missing_data  = "notBreaching"
}

resource "aws_cloudwatch_metric_alarm" "admin_alb_5xx_errors" {
  alarm_name          = "${local.environment}-admin-alb-5xx-errors"
  alarm_description   = "The DigiDeps admin ALB has recorded more than 3 target 5XX errors in an hour. Check admin ALB metrics and logs."
  actions_enabled     = var.account.environment.alarms_active
  alarm_actions       = [data.aws_sns_topic.alerts.arn, data.aws_sns_topic.extended_support_alarms.arn]
  ok_actions          = var.account.environment.is_production == 1 ? [data.aws_sns_topic.alerts.arn] : []
  comparison_operator = "GreaterThanThreshold"
  dimensions = {
    "LoadBalancer" = trimprefix(split(":", aws_lb.admin.arn)[5], "loadbalancer/")
  }
  evaluation_periods = 1
  metric_name        = "HTTPCode_Target_5XX_Count"
  namespace          = "AWS/ApplicationELB"
  period             = 3600
  statistic          = "Sum"
  tags               = var.default_tags
  threshold          = 3
  treat_missing_data = "notBreaching"
}

# ========== Response time alarms ==========

resource "aws_cloudwatch_metric_alarm" "frontend_alb_average_response_time" {
  alarm_name          = "${local.environment}-frontend-alb-response-time"
  alarm_description   = "DigiDeps frontend response time has exceeded 1 second in 7 of the last 10 minutes. Check ALB and ECS metrics."
  actions_enabled     = var.account.environment.alarms_active
  alarm_actions       = [data.aws_sns_topic.alerts.arn, data.aws_sns_topic.extended_support_alarms.arn]
  ok_actions          = var.account.environment.is_production == 1 ? [data.aws_sns_topic.alerts.arn] : []
  comparison_operator = "GreaterThanThreshold"
  dimensions = {
    "LoadBalancer" = trimprefix(split(":", aws_lb.front.arn)[5], "loadbalancer/")
  }
  datapoints_to_alarm       = 7
  evaluation_periods        = 10
  threshold                 = 1
  period                    = 60
  namespace                 = "AWS/ApplicationELB"
  metric_name               = "TargetResponseTime"
  statistic                 = "Average"
  insufficient_data_actions = []
  treat_missing_data        = "notBreaching"
  tags                      = var.default_tags
}

resource "aws_cloudwatch_log_metric_filter" "pre_registration_add_in_progress" {
  name           = "AdminCSVUploadInProgressFilter.${local.environment}"
  pattern        = "{ ($.service_name = \"api\") && ($.request_uri = \"/v2/org-deputyships\") }"
  log_group_name = aws_cloudwatch_log_group.opg_digi_deps.name

  metric_transformation {
    name          = "AdminCSVUploadInProgress.${local.environment}"
    namespace     = "DigiDeps/Error"
    value         = "1"
    default_value = "0"
  }
}

resource "aws_cloudwatch_metric_alarm" "admin_alb_average_response_time" {
  alarm_name                = "${local.environment}-admin-alb-response-time"
  alarm_actions             = [data.aws_sns_topic.alerts.arn, data.aws_sns_topic.extended_support_alarms.arn]
  ok_actions                = var.account.environment.is_production == 1 ? [data.aws_sns_topic.alerts.arn] : []
  comparison_operator       = "GreaterThanOrEqualToThreshold"
  alarm_description         = "DigiDeps admin has sustained slow responses outside CSV upload periods. Check admin ALB metrics and application logs."
  datapoints_to_alarm       = 7
  evaluation_periods        = 10
  threshold                 = 1.5
  insufficient_data_actions = []
  treat_missing_data        = "notBreaching"
  tags                      = var.default_tags

  metric_query {
    id          = "real_long_response"
    expression  = "IF((alb_response_times > 1 AND pre_registration_csv < 1), 1, 0)"
    label       = "LongResponseTime"
    return_data = "true"
  }

  metric_query {
    id = "alb_response_times"

    metric {
      metric_name = "TargetResponseTime"
      namespace   = "AWS/ApplicationELB"
      period      = "60"
      stat        = "Average"

      dimensions = {
        "LoadBalancer" = trimprefix(split(":", aws_lb.admin.arn)[5], "loadbalancer/")
      }
    }
  }

  metric_query {
    id = "pre_registration_csv"

    metric {
      metric_name = aws_cloudwatch_log_metric_filter.pre_registration_add_in_progress.metric_transformation[0].name
      namespace   = aws_cloudwatch_log_metric_filter.pre_registration_add_in_progress.metric_transformation[0].namespace
      period      = "60"
      stat        = "Maximum"
    }
  }
}

# ========== Hit max task count alarms ==========

resource "aws_cloudwatch_metric_alarm" "api_task_count_max" {
  alarm_name          = "${local.environment}-api-task-count-max"
  alarm_description   = "DigiDeps API ECS task count has exceeded the configured scaling limit. Check API service scaling and task count."
  actions_enabled     = var.account.environment.alarms_active
  alarm_actions       = [data.aws_sns_topic.alerts.arn, data.aws_sns_topic.extended_support_alarms.arn]
  ok_actions          = var.account.environment.is_production == 1 ? [data.aws_sns_topic.alerts.arn] : []
  comparison_operator = "GreaterThanThreshold"
  dimensions = {
    "ServiceName" = "api-${local.environment}"
  }
  evaluation_periods = 1
  metric_name        = "LiveTaskCount"
  namespace          = "AWS/ECS"
  period             = 60
  statistic          = "Sum"
  tags               = var.default_tags
  threshold          = var.account.ecs.scale_max == 0 ? 20 : var.account.ecs.scale_max
  treat_missing_data = "notBreaching"
}

resource "aws_cloudwatch_metric_alarm" "front_task_count_max" {
  alarm_name          = "${local.environment}-front-task-count-max"
  alarm_description   = "DigiDeps frontend ECS task count has exceeded the configured scaling limit. Check frontend service scaling and task count."
  actions_enabled     = var.account.environment.alarms_active
  alarm_actions       = [data.aws_sns_topic.alerts.arn, data.aws_sns_topic.extended_support_alarms.arn]
  ok_actions          = var.account.environment.is_production == 1 ? [data.aws_sns_topic.alerts.arn] : []
  comparison_operator = "GreaterThanThreshold"
  dimensions = {
    "ServiceName" = "front-${local.environment}"
  }
  evaluation_periods = 1
  metric_name        = "LiveTaskCount"
  namespace          = "AWS/ECS"
  period             = 60
  statistic          = "Sum"
  tags               = var.default_tags
  threshold          = var.account.ecs.scale_max == 0 ? 20 : var.account.ecs.scale_max
  treat_missing_data = "notBreaching"
}

# ========== DDOS Alarms ==========

resource "aws_cloudwatch_metric_alarm" "admin_ddos_attack_external" {
  alarm_name          = "${local.environment}-admin-ddos-detected"
  comparison_operator = "GreaterThanThreshold"
  evaluation_periods  = "3"
  metric_name         = "DDoSDetected"
  namespace           = "AWS/DDoSProtection"
  period              = "60"
  statistic           = "Average"
  threshold           = "0"
  alarm_description   = "AWS Shield has detected a potential DDoS attack against the DigiDeps admin service. Check Shield and ALB metrics."
  treat_missing_data  = "notBreaching"
  alarm_actions       = [data.aws_sns_topic.alerts.arn, data.aws_sns_topic.extended_support_alarms.arn]
  ok_actions          = var.account.environment.is_production == 1 ? [data.aws_sns_topic.alerts.arn] : []
  dimensions = {
    ResourceArn = aws_lb.admin.arn
  }
}

resource "aws_cloudwatch_metric_alarm" "front_ddos_attack_external" {
  alarm_name          = "${local.environment}-front-ddos-detected"
  comparison_operator = "GreaterThanThreshold"
  evaluation_periods  = "3"
  metric_name         = "DDoSDetected"
  namespace           = "AWS/DDoSProtection"
  period              = "60"
  statistic           = "Average"
  threshold           = "0"
  alarm_description   = "AWS Shield has detected a potential DDoS attack against the DigiDeps frontend. Check Shield and ALB metrics."
  treat_missing_data  = "notBreaching"
  alarm_actions       = [data.aws_sns_topic.alerts.arn, data.aws_sns_topic.extended_support_alarms.arn]
  ok_actions          = var.account.environment.is_production == 1 ? [data.aws_sns_topic.alerts.arn] : []
  dimensions = {
    ResourceArn = aws_lb.front.arn
  }
}

# Document Sync Alerts

resource "aws_cloudwatch_log_metric_filter" "document_queued_more_than_hour" {
  name           = "DocumentQueuedError.${local.environment}"
  pattern        = "[ts, ll = \"*NOTICE*\", q = \"queued_over_1_hour\", qv, p, pv, t, tv, e, ev, x1, x2]"
  log_group_name = aws_cloudwatch_log_group.opg_digi_deps.name

  metric_transformation {
    name          = "DocumentQueuedError.${local.environment}"
    namespace     = "DigiDeps/Error"
    value         = "$qv"
    default_value = "0"
  }
}

resource "aws_cloudwatch_log_metric_filter" "document_in_progress_more_than_hour" {
  name           = "DocumentProgressError.${local.environment}"
  pattern        = "[ts, ll = \"*NOTICE*\", q = \"queued_over_1_hour\", qv, p, pv, t, tv, e, ev, x1, x2]"
  log_group_name = aws_cloudwatch_log_group.opg_digi_deps.name

  metric_transformation {
    name          = "DocumentProgressError.${local.environment}"
    namespace     = "DigiDeps/Error"
    value         = "$pv"
    default_value = "0"
  }
}

resource "aws_cloudwatch_log_metric_filter" "document_temporary_error" {
  name           = "DocumentTemporaryError.${local.environment}"
  pattern        = "[ts, ll = \"*NOTICE*\", q = \"queued_over_1_hour\", qv, p, pv, t, tv, e, ev, x1, x2]"
  log_group_name = aws_cloudwatch_log_group.opg_digi_deps.name

  metric_transformation {
    name          = "DocumentTemporaryError.${local.environment}"
    namespace     = "DigiDeps/Error"
    value         = "$tv"
    default_value = "0"
  }
}

resource "aws_cloudwatch_log_metric_filter" "document_permanent_error" {
  name           = "DocumentPermanentError.${local.environment}"
  pattern        = "[ts, ll = \"*NOTICE*\", q = \"queued_over_1_hour\", qv, p, pv, t, tv, e, ev, x1, x2]"
  log_group_name = aws_cloudwatch_log_group.opg_digi_deps.name

  metric_transformation {
    name          = "DocumentPermanentError.${local.environment}"
    namespace     = "DigiDeps/Error"
    value         = "$ev"
    default_value = "0"
  }
}

resource "aws_cloudwatch_metric_alarm" "document_queued_more_than_hour" {
  alarm_name          = "${local.environment}-document-queued-over-1hr"
  alarm_description   = "DigiDeps documents have been queued for over an hour. Check document processing and application logs."
  statistic           = "Maximum"
  metric_name         = aws_cloudwatch_log_metric_filter.document_queued_more_than_hour.metric_transformation[0].name
  comparison_operator = "GreaterThanOrEqualToThreshold"
  threshold           = 1
  period              = 60
  evaluation_periods  = 1
  treat_missing_data  = "notBreaching"
  namespace           = aws_cloudwatch_log_metric_filter.document_queued_more_than_hour.metric_transformation[0].namespace
  alarm_actions       = [data.aws_sns_topic.alerts.arn, data.aws_sns_topic.extended_support_alarms.arn]
  ok_actions          = var.account.environment.is_production == 1 ? [data.aws_sns_topic.alerts.arn] : []
  actions_enabled     = var.account.environment.alarms_active
  tags                = var.default_tags
}

resource "aws_cloudwatch_metric_alarm" "document_progress_more_than_hour" {
  alarm_name          = "${local.environment}-document-progress-over-1hr"
  alarm_description   = "DigiDeps documents have been in progress for over an hour. Check document processing and application logs."
  statistic           = "Maximum"
  metric_name         = aws_cloudwatch_log_metric_filter.document_in_progress_more_than_hour.metric_transformation[0].name
  comparison_operator = "GreaterThanOrEqualToThreshold"
  threshold           = 1
  period              = 60
  evaluation_periods  = 1
  treat_missing_data  = "notBreaching"
  namespace           = aws_cloudwatch_log_metric_filter.document_in_progress_more_than_hour.metric_transformation[0].namespace
  alarm_actions       = [data.aws_sns_topic.alerts.arn, data.aws_sns_topic.extended_support_alarms.arn]
  ok_actions          = var.account.environment.is_production == 1 ? [data.aws_sns_topic.alerts.arn] : []
  actions_enabled     = var.account.environment.alarms_active
  tags                = var.default_tags
}

resource "aws_cloudwatch_metric_alarm" "document_temporary_error" {
  alarm_name          = "${local.environment}-document-temporary-error"
  alarm_description   = "DigiDeps has reported temporary document processing errors. Check document processing logs and retry status."
  statistic           = "Maximum"
  metric_name         = aws_cloudwatch_log_metric_filter.document_temporary_error.metric_transformation[0].name
  comparison_operator = "GreaterThanOrEqualToThreshold"
  threshold           = 1
  period              = 60
  evaluation_periods  = 1
  treat_missing_data  = "notBreaching"
  namespace           = aws_cloudwatch_log_metric_filter.document_temporary_error.metric_transformation[0].namespace
  alarm_actions       = [data.aws_sns_topic.alerts.arn, data.aws_sns_topic.extended_support_alarms.arn]
  ok_actions          = var.account.environment.is_production == 1 ? [data.aws_sns_topic.alerts.arn] : []
  actions_enabled     = var.account.environment.alarms_active
  tags                = var.default_tags
}

resource "aws_cloudwatch_metric_alarm" "document_permanent_error" {
  alarm_name          = "${local.environment}-document-permanent-error"
  alarm_description   = "DigiDeps has reported permanent document processing errors. Check application logs for failed documents."
  statistic           = "Maximum"
  metric_name         = aws_cloudwatch_log_metric_filter.document_permanent_error.metric_transformation[0].name
  comparison_operator = "GreaterThanOrEqualToThreshold"
  threshold           = 1
  period              = 60
  evaluation_periods  = 1
  treat_missing_data  = "notBreaching"
  namespace           = aws_cloudwatch_log_metric_filter.document_permanent_error.metric_transformation[0].namespace
  alarm_actions       = [data.aws_sns_topic.alerts.arn, data.aws_sns_topic.extended_support_alarms.arn]
  ok_actions          = var.account.environment.is_production == 1 ? [data.aws_sns_topic.alerts.arn] : []
  actions_enabled     = var.account.environment.alarms_active
  tags                = var.default_tags
}

# ========== Authentication breach detected ==========
data "aws_cloudwatch_log_group" "security_lambda" {
  name = "/aws/lambda/security"
}

resource "aws_cloudwatch_log_metric_filter" "authentication_breach" {
  name           = "AuthenticationBreach.${local.environment}"
  pattern        = "authentication_breach_detected"
  log_group_name = data.aws_cloudwatch_log_group.security_lambda.name

  metric_transformation {
    name          = "AuthenticationBreach.${local.environment}"
    namespace     = "DigiDeps/Error"
    value         = "1"
    default_value = "0"
  }
}

resource "aws_cloudwatch_metric_alarm" "authentication_breach" {
  alarm_name          = "${local.environment}-authentication-breach"
  alarm_description   = "DigiDeps security monitoring has detected possible authentication breaches. Check security Lambda logs."
  statistic           = "Sum"
  metric_name         = aws_cloudwatch_log_metric_filter.authentication_breach.metric_transformation[0].name
  comparison_operator = "GreaterThanOrEqualToThreshold"
  datapoints_to_alarm = 5
  evaluation_periods  = 5
  threshold           = 1
  period              = 60
  namespace           = aws_cloudwatch_log_metric_filter.authentication_breach.metric_transformation[0].namespace
  alarm_actions       = [data.aws_sns_topic.alerts.arn, data.aws_sns_topic.extended_support_alarms.arn]
  ok_actions          = var.account.environment.is_production == 1 ? [data.aws_sns_topic.alerts.arn] : []
  actions_enabled     = var.account.environment.alarms_active
  tags                = var.default_tags
}
