resource "aws_cloudwatch_metric_alarm" "ecs_network_tx_bytes" {
  alarm_name        = "${local.environment}-ecs-network-tx-bytes"
  alarm_description = "DigiDeps ECS average network transmission rate has exceeded 10,000,000 bytes/second in 3 of the last 5 minutes. Check ECS network metrics and outbound traffic."
  actions_enabled   = var.account.environment.alarms_active
  alarm_actions     = [data.aws_sns_topic.alerts.arn, data.aws_sns_topic.extended_support_alarms.arn]
  ok_actions        = var.account.environment.is_production == 1 ? [data.aws_sns_topic.alerts.arn] : []

  comparison_operator = "GreaterThanThreshold"
  evaluation_periods  = 5
  datapoints_to_alarm = 3
  threshold           = 10000000
  period              = 60

  namespace   = "ECS/ContainerInsights"
  metric_name = "NetworkTxBytes"
  statistic   = "Average"

  dimensions = {
    ClusterName = aws_ecs_cluster.main.name
  }

  treat_missing_data = "notBreaching"
  tags               = var.default_tags
}
