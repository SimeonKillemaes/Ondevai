# OndeVai × Distill: open items from OndeVai

For Maduabuchi (Distill). Answers to the OndeVai items in section 8 of `API_CONTRACT.md`. The contract changes these answers need are in draft 0.2 (section 9 of the contract).

## 1. Base URL

- App: `https://ondevai.onrender.com`
- API: `https://ondevai.onrender.com/api/v1`
- Health check: `https://ondevai.onrender.com/health` answers `{"status":"ok","database":"ok"}` when OndeVai is awake. The first call after a quiet period takes about a minute (Render free plan).

## 2. Paths

**Connect page (use case 1)**

```
https://ondevai.onrender.com/connect/distill?state=<state>&returnUrl=<your callback>
```

- `returnUrl` must start with `https://distill-ma7f.vercel.app/`. The contract proposes `https://distill-ma7f.vercel.app/connect/ondevai/callback`; please confirm your path.
- We redirect back to `returnUrl?code=<code>&state=<state>` or `returnUrl?error=cancelled&state=<state>`.

**Helper's task page (`returnUrl` in 4.1)**

```
https://ondevai.onrender.com/deliveries/{id}
```

- `{id}` is OndeVai's numeric request id, not the request code. Example: `https://ondevai.onrender.com/deliveries/32` for request `JNA2P7EF`.
- Our `returnUrl` has no query string of its own. Please add `?sessionId=…&result=…` to it.

## 3. Store names in OndeVai's store table

`storeName` from the receipt is compared with these names: equal when they are the same after ignoring capitals, accents, extra spaces and any part in brackets (contract 3.2). So `CONTINENTE BOM DIA FOZ` matches `Continente Bom Dia Foz`, and `CONTINENTE GAIA JARDIM` matches `Continente Gaia Jardim (Arrábida)`.

| id | name |
|---|---|
| 1 | Continente Matosinhos |
| 2 | Continente Bom Dia Porto Mota Pinto |
| 3 | Continente Bom Dia Cufra (Av. da Boavista) |
| 4 | Continente Bom Dia Via Rápida |
| 5 | Continente Antas |
| 6 | Continente Gaia Jardim (Arrábida) |
| 7 | Continente Bom Dia Foz |
| 8 | Continente Bom Dia Campo 24 de Agosto |

- Store 2 ("Porto Mota Pinto") may be printed differently on a receipt. Could you tell us how each store's name appears on a real receipt, as Distill reads it?

## 4. Real example of 3.1 from our demo data

Our demo data has two accepted requests, one per helper. Item ids, codes and stores are fixed. The times are relative to the moment the demo database is reset; this example assumes a reset at `2026-12-12T12:00:00+00:00`.

**Pedro (`pedro@example.com`)**

```
GET /api/v1/helpers/me/requests?status=accepted
Authorization: Bearer <OndeVai key>
X-Acting-User: pedro@example.com
```

```json
{
  "requests": [
    {
      "code": "JNA2P7EF",
      "status": "accepted",
      "requesterFirstName": "Joana",
      "acceptedAt": "2026-12-12T11:00:00+00:00",
      "deadline": "2026-12-13T10:00:00+00:00",
      "allowedStores": [
        { "id": 7, "name": "Continente Bom Dia Foz" }
      ],
      "items": [
        { "itemId": 101, "position": 1, "product": "Café moído 250 g", "brand": "Delta", "rule": "only_this_brand", "quantity": 1 },
        { "itemId": 102, "position": 2, "product": "Açúcar branco 1 kg", "brand": null, "rule": "other_brand_ok", "quantity": 1 },
        { "itemId": 103, "position": 3, "product": "Queijo flamengo fatiado", "brand": "Limiano", "rule": "other_brand_ok", "quantity": 1 }
      ]
    }
  ]
}
```

**Inês (`ines@example.com`)**

```json
{
  "requests": [
    {
      "code": "RUI9P5XC",
      "status": "accepted",
      "requesterFirstName": "Rui",
      "acceptedAt": "2026-12-12T10:00:00+00:00",
      "deadline": "2026-12-13T08:00:00+00:00",
      "allowedStores": [
        { "id": 1, "name": "Continente Matosinhos" },
        { "id": 3, "name": "Continente Bom Dia Cufra (Av. da Boavista)" }
      ],
      "items": [
        { "itemId": 8, "position": 1, "product": "Detergente da loiça", "brand": "Fairy", "rule": "other_brand_ok", "quantity": 1 },
        { "itemId": 9, "position": 2, "product": "Fraldas tamanho 4", "brand": "Dodot", "rule": "only_this_brand", "quantity": 1 },
        { "itemId": 10, "position": 3, "product": "Iogurtes naturais (pack de 4)", "brand": null, "rule": "other_brand_ok", "quantity": 2 }
      ]
    }
  ]
}
```

Notes:
- The contract's examples also use the code `JNA2P7EF` and item ids 101–103, but with other products; those examples are illustrative. The products above are the real ones.
- OndeVai stores one name field per user; `requesterFirstName` is its first word.
- Any other demo user, for example `ana@example.com`, gets `{ "requests": [] }` (after connecting).
