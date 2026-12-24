include Makefile.checks.mk
include Makefile.devsetup.mk
#COLORS
GREEN  := $(shell tput -Txterm setaf 2)
WHITE  := $(shell tput -Txterm setaf 7)
YELLOW := $(shell tput -Txterm setaf 3)
RESET  := $(shell tput -Txterm sgr0)


.PHONY: playwright-test playwright-report playwright-lint \
        playwright-ui playwright-check-format playwright-format

# Add the following 'help' target to your Makefile
# And add help text after each target name starting with '\#\#'
# A category can be added with @category
# This was made possible by https://gist.github.com/prwhite/8168133#gistcomment-1727513
HELP_FUN = \
    %help; \
    while(<>) { push @{$$help{$$2 // 'options'}}, [$$1, $$3] if /^([a-zA-Z0-9\-]+)\s*:.*\#\#(?:@([a-zA-Z\-]+))?\s(.*)$$/ }; \
    print "usage: make [target]\n\n"; \
    for (sort keys %help) { \
    print "${WHITE}$$_:${RESET}\n"; \
    for (@{$$help{$$_}}) { \
    $$sep = " " x (32 - length $$_->[0]); \
    print "  ${YELLOW}$$_->[0]${RESET}$$sep${GREEN}$$_->[1]${RESET}\n"; \
    }; \
    print "\n"; }

help: ##@other Show this help.
	@perl -e '$(HELP_FUN)' $(MAKEFILE_LIST)

APP_CONTAINERS := frontend-app api-app admin-app
REDIS_CONTAINERS := redis-frontend redis-api

.ONESHELL:
.SHELL := /usr/bin/bash

create-app: build-app up-app reset-database reset-fixtures ##@application Brings up app with DB reset and a full no-cache build

build-app: down-app build-js ##@application Brings up app with a full no-cache build
	docker container prune --force
	docker compose build --no-cache

ADDITIONAL_CONFIG = -f docker-compose.override.yml

up-app: ##@application Brings the app up and mounts local folders
	COMPOSE_HTTP_TIMEOUT=90 docker compose -f docker-compose.yml ${ADDITIONAL_CONFIG} up -d --remove-orphans load-balancer

up-app-rebuild: ##@application Brings up app with a basic rebuild
	$(MAKE) down-app
	$(MAKE) build-js
	docker container prune --force
	COMPOSE_HTTP_TIMEOUT=90 docker compose -f docker-compose.yml ${ADDITIONAL_CONFIG} up -d --remove-orphans --build load-balancer
	$(MAKE) cache-clear

up-app-xdebug: ##@application Brings the app up, rebuilds containers and enabled xdebug in api and client (see DEBUGGING.md for config and setup)
	REQUIRE_XDEBUG_CLIENT=1 REQUIRE_XDEBUG_API=1 XDEBUG_IDEKEY_API=PHPSTORM-API XDEBUG_IDEKEY_CLIENT=PHPSTORM-CLIENT docker compose up -d --build --remove-orphans load-balancer

up-app-xdebug-client: ##@application Brings the app up, rebuilds containers and enabled xdebug in client
	REQUIRE_XDEBUG_CLIENT=1 XDEBUG_IDEKEY_CLIENT=PHPSTORM docker compose up -d --build --remove-orphans load-balancer

up-app-xdebug-client-cachegrind: ##@application Brings the app up, rebuilds containers and enabled xdebug in client with cachegrind being captured
 	REQUIRE_XDEBUG_CLIENT=1 XDEBUG_IDEKEY_CLIENT=PHPSTORM docker compose -f docker-compose.yml -f docker-compose.cachegrind.yml up -d --build --remove-orphans load-balancer

up-app-xdebug-api: ##@application Brings the app up, rebuilds containers and enabled xdebug in client
	REQUIRE_XDEBUG_API=1 XDEBUG_IDEKEY_API=PHPSTORM docker compose up -d --build --remove-orphans load-balancer

up-app-xdebug-api-cachegrind: ##@application Brings the app up, rebuilds containers and enabled xdebug in client with cachegrind
	REQUIRE_XDEBUG_API=1 XDEBUG_IDEKEY_API=PHPSTORM docker compose -f docker-compose.yml -f docker-compose.cachegrind.yml up -d --build --remove-orphans load-balancer

down-app: ##@application Tears down the app
	docker compose down -v --remove-orphans

tag := "v2"
profile := "v2-tests-browserkit"
end-to-end-tests: up-app cache-clear reset-database ##@end-to-end-tests Brings the app up using test env vars (see test.env); optionally pass profile, and suite and tag to run within that profile
ifdef suite
	APP_DEBUG=0 docker compose -f docker-compose.yml -f docker-compose.override.yml run --rm end-to-end-tests sh ./tests/Behat/run-tests.sh --profile $(profile) --tags @$(tag) --suite $(suite)
else
	APP_DEBUG=0 docker compose -f docker-compose.yml ${ADDITIONAL_CONFIG} run --rm end-to-end-tests sh ./tests/Behat/run-tests.sh --profile $(profile) --tags @$(tag)
endif

end-to-end-tests-parallel: ##@end-to-end-tests Rerun the end to end tests in parallel (requires you to have run end-to-end-tests previously)
	APP_DEBUG=0 docker compose -f docker-compose.yml ${ADDITIONAL_CONFIG} run --rm end-to-end-tests sh ./tests/Behat/run-tests.sh --tags @v2_sequential
	APP_DEBUG=0 docker compose -f docker-compose.yml ${ADDITIONAL_CONFIG} run --rm end-to-end-tests sh ./tests/Behat/run-tests-parallel.sh --tags "@v2&&~@v2_sequential"

client-unit-tests: ##@unit-tests Run the client unit tests
	docker compose -f docker-compose.yml ${ADDITIONAL_CONFIG} run -e APP_ENV=test -e APP_DEBUG=0 --rm client-unit-tests sh scripts/client-unit-tests.sh cov-html

api-unit-tests: ##@unit-tests Run the api unit tests
	docker compose -f docker-compose.yml ${ADDITIONAL_CONFIG} run -e APP_ENV=test -e APP_DEBUG=0 --rm api-unit-tests sh scripts/api_unit_test.sh cov-html

INTEGRATION_SELECTION := selection-all
api-integration-tests: reset-database-integration-tests ##@integration-tests Run the api integration tests
	docker compose -f docker-compose.yml ${ADDITIONAL_CONFIG} run -e APP_ENV=test -e APP_DEBUG=0 --rm api-integration-tests sh scripts/setup_application_sql_query.sh
	docker compose -f docker-compose.yml ${ADDITIONAL_CONFIG} run -e APP_ENV=test -e APP_DEBUG=0 --rm api-integration-tests sh scripts/api_integration_test.sh ${INTEGRATION_SELECTION}

api-integration-tests-solo: reset-database-integration-tests ##@integration-tests Run individual api integration test
	# Example command: make api-integration-test-solo suite=Controller/AuthControllerTest.php test_case=testBruteForceSameEmail (test case argument is optional)
	docker compose -f docker-compose.yml ${ADDITIONAL_CONFIG} run -e APP_ENV=test -e APP_DEBUG=0 --rm api-integration-tests sh scripts/api_integration_test.sh selection-solo $(suite) $(test_case)

reset-database-integration-tests: ##@database Resets the DB schema and runs migrations
	docker compose -f docker-compose.yml ${ADDITIONAL_CONFIG} run --rm api-integration-tests sh scripts/reset_db_structure.sh local

reset-database: ##@database Resets the DB schema and runs migrations
	docker compose run --rm api-app sh scripts/reset_db_structure.sh local

reset-fixtures: ##@database Resets the DB contents and reloads fixtures
	docker compose run --rm api-app sh scripts/reset_db_fixtures.sh local

db-terminal: ##@database Login to the database via the terminal
	docker compose exec -it postgres sh -c "psql -U api"

api-logs: ##@logs Follow the API logs
	docker compose logs api-webserver api-app --follow

front-logs: ##@logs Follow the frontend logs
	docker compose logs frontend-webserver frontend-app --follow

admin-logs: ##@logs Follow the admin logs
	docker compose logs admin-webserver admin-app --follow

redis-clear: ##@database Clears out all the data from redis (session related tokens)
	for c in ${REDIS_CONTAINERS} ; do \
	  docker compose exec $$c redis-cli flushall; \
	  echo "$$c: redis cleared." ; \
	done

cache-clear: ##@application Clear the cache of the application
	docker compose exec api-app sh -c "rm -rf var/cache/*" && \
	docker compose exec frontend-app sh -c "rm -rf var/cache/*" && \
	docker compose exec admin-app sh -c "rm -rf var/cache/*" && \
	echo "Cache reset"

enable-debug: ##@application Puts app in dev mode and enables debug (so the app has toolbar/profiling)
	for c in ${APP_CONTAINERS} ; do \
	  APP_ENV=dev APP_DEBUG=1 docker compose up -d --no-deps $$c; \
	  echo "$$c: debug enabled." ; \
	done

disable-debug: ##@application Puts app in dev mode and disables debug (so the app runs faster, but no toolbar/profiling)
	for c in ${APP_CONTAINERS} ; do \
	  APP_ENV=dev APP_DEBUG=0 docker compose up -d --no-deps $$c; \
	  echo "$$c: debug disabled." ; \
	done

PHPSTAN_LEVEL := max
phpstan-api: ##@static-analysis Runs PHPStan against API. Defaults to max level but supports passing level as an arg e.g. level=1
	docker compose -f docker-compose.yml -f docker-compose.override.yml run --no-deps --rm api-app vendor/bin/phpstan analyse --memory-limit=1G --level=$(PHPSTAN_LEVEL)

phpstan-api-baseline:
	docker compose -f docker-compose.yml -f docker-compose.override.yml run --no-deps --rm api-app vendor/bin/phpstan --memory-limit=1G --generate-baseline

phpstan-client: ##@static-analysis Runs PHPStan against client. Defaults to max level but supports passing level as an arg e.g. level=1
	docker compose -f docker-compose.yml -f docker-compose.override.yml run --no-deps --rm frontend-app vendor/bin/phpstan analyse --memory-limit=1G --level=$(PHPSTAN_LEVEL)

phpstan-client-baseline:
	docker compose -f docker-compose.yml -f docker-compose.override.yml run --no-deps --rm frontend-app vendor/bin/phpstan --memory-limit=1G --generate-baseline

get-audit-logs: ##@localstack Get audit log groups by passing event name e.g. get-audit-logs event_name=ROLE_CHANGED (see client/Audit/src/service/Audit/AuditEvents)
	docker compose exec localstack awslocal logs get-log-events --log-group-name audit-local --log-stream-name $(event_name)

composer-api: ##@application Runs composer on Api
	docker compose run --rm --volume ~/.composer:/tmp --volume ${PWD}/api/app:/app --volume ${PWD}/common:/common composer install ${COMPOSER_ARGS}

composer-client: ##@application Runs composer on Client
	docker compose run --rm --volume ~/.composer:/tmp --volume ${PWD}/client/app:/app --volume ${PWD}/common:/common composer install ${COMPOSER_ARGS}

composer-common: ##@application Runs composer on Common
	docker compose run --rm --volume ~/.composer:/tmp --volume ${PWD}/common:/app composer install ${COMPOSER_ARGS}

composer-client-update: ##@application Updates packages on Client
	docker compose run --rm --volume ~/.composer:/tmp --volume "${PWD}/client/app:/app" --volume "${PWD}/common:/common" composer sh -c 'composer update --with-all-dependencies && composer bump'

composer-api-update: ##@application Updates packages on Api
	docker compose run --rm --volume ~/.composer:/tmp --volume ${PWD}/api/app:/app --volume ${PWD}/common:/common composer sh -c 'composer update --with-all-dependencies && composer bump'

composer-client-audit: ##@application Runs audit composer on Client
	docker compose run --rm --volume ~/.composer:/tmp --volume ${PWD}/client/app:/app --volume ${PWD}/common:/common composer audit ${COMPOSER_ARGS}

composer-common-audit: ##@application Runs audit composer on Common
	docker compose run --rm --volume ~/.composer:/tmp --volume ${PWD}/common:/app composer audit ${COMPOSER_ARGS}

composer-api-audit: ##@application Runs audit composer on Api
	docker compose run --rm --volume ~/.composer:/tmp --volume ${PWD}/api/app:/app --volume ${PWD}/common:/common composer audit ${COMPOSER_ARGS}

composer-client-fix: ##@application Runs fix composer package on Client (eg make composer-client-fix package=mypackage)
	docker compose run --rm \
	--volume ~/.composer:/tmp \
	--volume ${PWD}/client/app:/app \
	--volume ${PWD}/common:/common \
	composer sh -c 'composer update $(package) --with-all-dependencies --no-scripts && composer bump'

composer-api-fix: ##@application Runs fix composer package on Api (eg make composer-api-fix package=mypackage)
	docker compose run --rm \
	--volume ~/.composer:/tmp \
	--volume ${PWD}/api/app:/app \
	--volume ${PWD}/common:/common \
	composer sh -c 'composer update $(package) --with-all-dependencies --no-scripts && composer bump'

composer-common-fix: ##@application Runs fix composer package on Common (eg make composer-common-fix package=mypackage)
	docker compose run --rm \
	--volume ~/.composer:/tmp \
	--volume ${PWD}/common:/app \
	composer sh -c 'composer update $(package) --with-all-dependencies --no-scripts && composer bump'

js-update: ##@javascript Update JS dependencies
	docker compose -f docker-compose.yml ${ADDITIONAL_CONFIG} run --rm \
		-v "${PWD}/client/resources:/app" \
		-e NODE_ENV=development \
		node-js npm update

js-lint: ##@javascript Lint JS resources
	docker compose -f docker-compose.yml ${ADDITIONAL_CONFIG} run --rm node-js npm run lint

js-fix: ##@javascript Automatically fix JS linting issues
	docker compose -f docker-compose.yml ${ADDITIONAL_CONFIG} run --rm node-js npm run fix

js-test: ##@javascript Run JS tests
	docker compose -f docker-compose.yml ${ADDITIONAL_CONFIG} run --rm node-js npm run test

TEST:='all'
js-test-single: ##@javascript Allows you to do make js-test-single TEST='Currency Formatting' to run tests whose describe matches the string
	docker compose -f docker-compose.yml ${ADDITIONAL_CONFIG} run --rm node-js npm run test -- -t ${TEST}

build-js: ##@javascript Build JS resources
	docker compose build resources --no-cache
	docker compose up resources

zap-admin: up-app reset-database reset-fixtures ##@zap Run ZAP against local admin
	docker compose -f docker-compose.yml -f docker-compose.commands.yml up zap-admin

zap-front: up-app reset-database reset-fixtures ##@zap Run ZAP against local frontend
	docker compose -f docker-compose.yml -f docker-compose.commands.yml up zap-front

smoke-tests: ##@smoke-tests Run smoke tests (requires app to be up)
	docker compose build orchestration
	docker compose run --remove-orphans orchestration sh tests/run-smoke-tests.sh

smoke-tests-local: up-app reset-database reset-fixtures ##@smoke-tests Run smoke tests (requires app to be up)
	docker compose build orchestration
	docker compose run -e ENVIRONMENT=local --remove-orphans orchestration sh tests/run-smoke-tests.sh

anonymise: ##@anonymise Run anonymise scripts
	docker compose run orchestration ./anonymisation/anonymise

resilience-tests: ##@resilience-tests Run resilience tests (requires app to be up)
	docker compose build orchestration
	docker compose run -e LOG_AND_CONTINUE=true --remove-orphans orchestration sh tests/run-resilience-tests.sh

sql-custom-command-insert: ##@sql-custom-command Run SQL insert custom command
	docker compose -f docker-compose.commands.yml build sql-custom-command
	docker compose -f docker-compose.commands.yml run --remove-orphans sql-custom-command $(workspace) insert --sql_file=_run.sql --verification_sql_file=_verification.sql --expected_before=$(before) --expected_after=$(after) --maximum_rows_affected=$(max)

sql-custom-command-get: ##@sql-custom-command Run SQL get custom command
	docker compose -f docker-compose.commands.yml build sql-custom-command
	docker compose -f docker-compose.commands.yml run --remove-orphans sql-custom-command $(workspace) get --query_id=$(id)

sql-custom-command-sign-off: ##@sql-custom-command Run SQL sign off custom command
	docker compose -f docker-compose.commands.yml build sql-custom-command
	docker compose -f docker-compose.commands.yml run --remove-orphans sql-custom-command $(workspace) sign_off --query_id=$(id)

sql-custom-command-execute: ##@sql-custom-command Run SQL execute custom command
	docker compose -f docker-compose.commands.yml build sql-custom-command
	docker compose -f docker-compose.commands.yml run --remove-orphans sql-custom-command $(workspace) execute --query_id=$(id)

sql-custom-command-revoke: ##@sql-custom-command Run SQL revoke custom command
	docker compose -f docker-compose.commands.yml build sql-custom-command
	docker compose -f docker-compose.commands.yml run --remove-orphans sql-custom-command $(workspace) revoke --query_id=$(id)

set-feature-flag: ##@localstack Set a particular feature flags value e.g. set-feature-flag name=multi-accounts value=1
	docker compose exec localstack awslocal ssm put-parameter --name "/local/flag/$(name)" --value "$(value)" --type String --overwrite

security-tests: ##@unit-tests Run the unit tests for IP blocking lambda.
	docker compose -f docker-compose.commands.yml build --progress plain security-tests
	docker compose -f docker-compose.commands.yml up security-tests

anonymisation-tests: ##@unit-tests Run the unit tests for data anonymisation.
	docker compose -f docker-compose.commands.yml up anonymisation-tests

common-phpunit: ##@unit-tests Run the common unit tests.
	docker compose run composer-common-phpunit

common-phpstan: ##@static-analysis Runs PHPStan against common.
	docker compose run composer-common-phpstan

phpstan-regenerate: ##@static-analysis Regenerate PHPStan.
	(cd ./common && composer run lint:phpstan)
	(cd ./api/app && composer run lint:phpstan:baseline)
	(cd ./client/app && composer run lint:phpstan:baseline)
	composer run lint:phpstan:baseline

phpstan-regenerate-force: ##@static-analysis Regenerate by force PHPStan.
	(cd ./api/app && composer run lint:phpstan:baseline:force)
	(cd ./client/app && composer run lint:phpstan:baseline:force)
	composer run lint:phpstan:baseline:force

playwright-test: ##@playwright Runs playwright tests suite.
	docker compose build playwright-tests
	docker compose run --rm playwright-tests test

playwright-report: ##@playwright Shows report of last run in the browser.
	docker compose build playwright-tests
	docker compose run --rm -p 9323:9323 playwright-tests show-report

playwright-lint: ##@playwright Runs eslint on all tests.
	docker compose build playwright-tests
	docker compose run --rm playwright-tests lint

playwright-lint-fix: ##@playwright Runs eslint on all tests and fixes any fixable issues.
	docker compose build playwright-tests
	docker compose run --rm playwright-tests lint-fix

playwright-ui: ##@playwright Runs tests in UI interface for debugging.
	docker compose build playwright-tests
	docker compose run --rm -p 9525:9525 playwright-tests ui

playwright-check-format: ##@playwright Checks formatting of tests.
	docker compose build playwright-tests
	docker compose run --rm playwright-tests check-format

playwright-format: ##@playwright Formats the tests.
	docker compose build playwright-tests
	docker compose run --rm playwright-tests format

playwright-typecheck: ##@playwright Typechecks the tests.
	docker compose build playwright-tests
	docker compose run --rm playwright-tests typecheck

audit-ga: ##@github-actions Audit github actions.
	docker compose -f docker-compose.commands.yml build audit-ga
	docker compose -f docker-compose.commands.yml up audit-ga

frontend-apk-upgrade: ##@apk-upgrades Upgrade pinned frontend apk versions.
	docker compose -f docker-compose.commands.yml build --no-cache frontend-apk-upgrade
	docker compose -f docker-compose.commands.yml up frontend-apk-upgrade
	docker cp opg-digideps-frontend-apk-upgrade:/var/www/Dockerfile ./client/docker/app/Dockerfile

api-apk-upgrade: ##@apk-upgrades Upgrade pinned api apk versions.
	docker compose -f docker-compose.commands.yml build --no-cache api-apk-upgrade
	docker compose -f docker-compose.commands.yml up api-apk-upgrade
	docker cp opg-digideps-api-apk-upgrade:/var/www/Dockerfile ./api/docker/app/Dockerfile

htmltopdf-apk-upgrade: ##@apk-upgrades Upgrade pinned htmltopdf apk versions.
	docker compose -f docker-compose.commands.yml build --no-cache htmltopdf-apk-upgrade
	docker compose -f docker-compose.commands.yml up htmltopdf-apk-upgrade
	docker cp opg-digideps-htmltopdf-apk-upgrade:/Dockerfile ./htmltopdf/Dockerfile

check-php-cs-fixer: ##@php-cs-fixer Check php-cs-fixer.
	CHANGED_PHP_FILES="$(shell git diff --diff-filter=d --name-only origin/main... -- '**/*.php' | xargs)" \
	docker compose -f docker-compose.commands.yml up --build --exit-code-from php-cs-fixer php-cs-fixer
