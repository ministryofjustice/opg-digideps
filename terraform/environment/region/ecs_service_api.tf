resource "aws_ecs_task_definition" "api" {
  family                   = "api-${local.environment}"
  requires_compatibilities = ["FARGATE"]
  network_mode             = "awsvpc"
  cpu                      = 512
  memory                   = 1024
  container_definitions    = "[${local.api_web}, ${local.api_container}]"
  task_role_arn            = aws_iam_role.api.arn
  execution_role_arn       = aws_iam_role.execution_role_db.arn
  runtime_platform {
    cpu_architecture        = "ARM64"
    operating_system_family = "LINUX"
  }
  tags = var.default_tags
}

resource "aws_ecs_service" "api" {
  name                    = aws_ecs_task_definition.api.family
  cluster                 = aws_ecs_cluster.main.id
  task_definition         = aws_ecs_task_definition.api.arn
  desired_count           = var.account.ecs.primary_task_count
  platform_version        = "1.4.0"
  enable_ecs_managed_tags = true
  propagate_tags          = "SERVICE"
  wait_for_steady_state   = var.account.ecs.wait_for_steady_state
  tags                    = var.default_tags

  network_configuration {
    security_groups  = [module.api_service_security_group.id]
    subnets          = data.aws_subnet.application[*].id
    assign_public_ip = false
  }

  service_connect_configuration {
    enabled   = true
    namespace = aws_service_discovery_http_namespace.cloudmap_namespace.arn
    service {
      discovery_name = "api"
      port_name      = "api-port"
      client_alias {
        dns_name = "api"
        port     = 8080
      }
    }
  }

  service_registries {
    registry_arn = aws_service_discovery_service.api_ecs.arn
  }

  capacity_provider_strategy {
    capacity_provider = local.capacity_provider
    weight            = 1
  }

  deployment_controller {
    type = "ECS"
  }

  deployment_circuit_breaker {
    enable   = false
    rollback = false
  }
}

resource "aws_service_discovery_service" "api_ecs" {
  name = "api"

  dns_config {
    namespace_id = aws_service_discovery_private_dns_namespace.internal_ecs.id

    dns_records {
      ttl  = 10
      type = "A"
    }

    routing_policy = "MULTIVALUE"
  }
}


locals {
  api_web = jsonencode(
    {
      cpu         = 0,
      essential   = true,
      image       = local.images.api-webserver,
      mountPoints = [],
      name        = "api_web",
      user        = "nginx"
      portMappings = [{
        name          = "api-port",
        containerPort = 8080,
        hostPort      = 8080,
        protocol      = "tcp"
      }],
      volumesFrom = [],
      logConfiguration = {
        logDriver = "awslogs",
        options = {
          awslogs-group         = aws_cloudwatch_log_group.opg_digi_deps.name,
          awslogs-region        = "eu-west-1",
          awslogs-stream-prefix = "${aws_iam_role.api.name}.web"
        }
      },
      environment = [
        { name = "APP_HOST", value = "127.0.0.1" },
        { name = "APP_PORT", value = "9000" }
      ]
    }
  )
  api_container = jsonencode(
    {
      cpu         = 0,
      essential   = true,
      image       = local.images.api,
      mountPoints = [],
      name        = "api_app",
      user        = "www-data"
      portMappings = [{
        containerPort = 9000,
        hostPort      = 9000,
        protocol      = "tcp"
      }],
      healthCheck = {
        command : [
          "CMD-SHELL",
          "/opt/scripts/health-check.sh"
        ],
        interval = 30,
        timeout  = 5,
        retries  = 3
      },
      volumesFrom = [],
      stopTimeout = 60,
      logConfiguration = {
        logDriver = "awslogs",
        options = {
          awslogs-group         = aws_cloudwatch_log_group.opg_digi_deps.name,
          awslogs-region        = "eu-west-1",
          awslogs-stream-prefix = "${aws_iam_role.api.name}.app"
        }
      },
      secrets = [
        {
          name      = "DATABASE_PASSWORD",
          valueFrom = data.aws_secretsmanager_secret.database_password.arn
        },
        {
          name      = "SECRET",
          valueFrom = data.aws_secretsmanager_secret.api_secret.arn
        },
        {
          name      = "SECRETS_ADMIN_KEY",
          valueFrom = data.aws_secretsmanager_secret.admin_api_client_secret.arn
        },
        {
          name      = "SECRETS_FRONT_KEY",
          valueFrom = data.aws_secretsmanager_secret.front_api_client_secret.arn
        },
        {
          name      = "APP_DB_PASSWORD",
          valueFrom = data.aws_secretsmanager_secret.application_db_password.arn
        },
        {
          name      = "VALIDATION_KEY_PEPPER",
          valueFrom = data.aws_secretsmanager_secret.validation_key_pepper.arn
        },
        {
          name      = "NOTIFY_API_KEY",
          valueFrom = data.aws_secretsmanager_secret.front_notify_api_key.arn
        }
      ],
      environment = concat(local.api_base_variables, local.api_service_variables, local.api_service_app_variables)
    }
  )
}

# Additional definition for memory intensive commands (only app needed)
resource "aws_ecs_task_definition" "api_high_memory" {
  family                   = "api-high-memory-${local.environment}"
  requires_compatibilities = ["FARGATE"]
  network_mode             = "awsvpc"
  cpu                      = 1024
  memory                   = 2048
  container_definitions    = "[${local.api_container}]"
  task_role_arn            = aws_iam_role.api.arn
  execution_role_arn       = aws_iam_role.execution_role_db.arn
  runtime_platform {
    cpu_architecture        = "ARM64"
    operating_system_family = "LINUX"
  }
  tags = var.default_tags
}

# Additional definition for task overrides based on api container
module "api_task_override" {
  source = "./modules/task"
  name   = "api-task-override"

  cluster_name          = aws_ecs_cluster.main.name
  container_definitions = "[${local.api_container}]"
  tags                  = var.default_tags
  environment           = local.environment
  execution_role_arn    = aws_iam_role.execution_role_db.arn
  subnet_ids            = data.aws_subnet.application[*].id
  task_role_arn         = aws_iam_role.integration_tests.arn
  security_group_id     = module.api_service_security_group.id
  cpu                   = 1024
  memory                = 2048
  architecture          = "ARM64"
  os                    = "LINUX"
  override              = []
  service_name          = "api_app"
}
