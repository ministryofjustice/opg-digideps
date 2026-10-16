```mermaid
flowchart TD
    subgraph Csv
        ReadDeputyshipCsv
        ReadLayCsv
        ReadPaProCsv
    end
    subgraph Client
        CreateSiriusClients --> LinkSiriusClients
        LinkSiriusClients --> UpdateClients
        UpdateClients --> CreateClients
        CreateClients -.-> LinkSiriusClients2{{LinkSiriusClients}}
    end
    subgraph Deputy
        CreateSiriusDeputies --> LinkSiriusDeputies
        LinkSiriusDeputies --> UpdateDeputies
        UpdateDeputies --> CreateDeputies
        CreateDeputies -.-> LinkSiriusDeputies2{{LinkSiriusDeputies}}
    end
    subgraph Organisation
        CreateSiriusOrganisations --> LinkSiriusOrganisations
        LinkSiriusOrganisations --> UpdateOrganisations
        UpdateOrganisations --> CreateOrganisations
        CreateOrganisations -.-> LinkSiriusOrganisations2{{LinkSiriusOrganisations}}
    end
    subgraph CourtOrder
        CreateSiriusCourtOrders --> LinkSiriusCourtOrders
        LinkSiriusCourtOrders --> UpdateCourtOrders
        UpdateCourtOrders --> CreateCourtOrders
        CreateCourtOrders -.-> LinkSiriusCourtOrders2{{LinkSiriusCourtOrders}}
    end

    ReadLayCsv --> CreateSiriusClients
    ReadLayCsv --> CreateSiriusDeputies
    ReadPaProCsv --> CreateSiriusClients
    ReadPaProCsv --> CreateSiriusDeputies
    ReadPaProCsv --> CreateSiriusOrganisations
    ReadDeputyshipCsv --> CreateSiriusCourtOrders

    CreateClients --> CreateCourtOrders
    CreateOrganisations --> CreateDeputies

    CreateCourtOrders ----> TransitionCourtOrderSiblings
    CreateCourtOrders ----> UpdateCourtOrderDeputies
    CreateDeputies ----> UpdateCourtOrderDeputies

    subgraph UpdateCourtOrderDetails
        direction TB
        TransitionCourtOrderSiblings --> TransitionCourtOrderKinds
        UpdateCourtOrderDeputies --> TransitionCourtOrderKinds
        UpdateCourtOrderDeputies --> UpdateCourtOrderDeputyTypes
    end
    TransitionCourtOrderKinds --> UpdateSubTypeStep
    UpdateCourtOrderDeputyTypes --> UpdateSubTypeStep

    subgraph Report
        direction TB
        UpdateSubTypeStep --> TransitionFromHybridStep
        TransitionFromHybridStep --> TransitionIntoHybridStep
        TransitionIntoHybridStep --> CreateReports
    end


```
---

Orders without report will receive one in next step

| from/to | single | dual | hybrid |
|:---:|:---:|:---:|:---:|
| single | n/a | n/a | add link |
| dual | n/a | n/a | add link |
| hybrid | remove link | remove link | remove then add link |
