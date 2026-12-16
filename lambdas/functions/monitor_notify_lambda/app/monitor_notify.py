import logging
import os
import json
from message_generation.alarm import alarm_message
from message_generation.github_actions import github_actions_message
from message_generation.cloudwatch_business import cloudwatch_business_message
from message_generation.cloudwatch import cloudwatch_message
from message_generation.anomaly import anomaly_detection_message
from message_sending.send import send_message

# Create a logger instance
logger = logging.getLogger(__name__)
logger.setLevel("INFO")


def valid_alarm_name(topic, subject):
    topic = topic.lower()
    subject = subject.lower()

    if "custom_cloudwatch_alarms" in topic:
        return "alarm:" in subject and (
            "breakglass" in subject or ("data" in subject and "access" in subject)
        )

    if "alerts" in topic:
        return "alarm:" in subject

    # Unknown alarm types are accepted to avoid missing notifications
    # if SNS topic names change.
    return True


def generate_message(event):
    payload = ""
    if "Records" in event:
        for record in event["Records"]:
            if "Sns" in record:
                message = json.loads(record["Sns"]["Message"])
                subject = record["Sns"]["Subject"]
                topic_arn = record["Sns"]["TopicArn"]
                region = topic_arn.split(":")[3]
                valid = valid_alarm_name(topic_arn, subject)

                alarm_name = message.get("AlarmName", "Unknown")
                alarm_state = message.get("NewStateValue", "Unknown")

                logger.info(
                    "CloudWatch alarm received: name=%s, state=%s, valid=%s",
                    alarm_name,
                    alarm_state,
                    valid,
                )

                if "AlarmName" in message and alarm_state == "ALARM" and valid:
                    payload = alarm_message(message, region)

    elif "GithubActions" in event:
        message = event["GithubActions"]
        payload = github_actions_message(message)

    elif "scheduled-event-detail" in event:
        message = event["scheduled-event-detail"]
        if "business_functionality_" in message["job-name"]:
            payload = cloudwatch_business_message(message)
        elif "anomaly_detection_" in message["job-name"]:
            payload = anomaly_detection_message(message)
        else:
            payload = cloudwatch_message(message)
    else:
        logger.warning("Unknown event. No actions performed")

    return payload


def lambda_handler(event, context):
    payload = generate_message(event)

    pause_notifications = os.getenv("PAUSE_NOTIFICATIONS", "0")
    if pause_notifications == "1":
        return 0

    response = send_message(payload)
    return response
