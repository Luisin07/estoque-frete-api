# Estoque e Frete API

![Testes](https://github.com/Luisin07/estoque-frete-api/actions/workflows/tests.yml/badge.svg)

API REST em **Laravel** para produtos, pedidos, estoque e frete, construída a partir de dois problemas reais que corrigi em produção quando trabalhava com e-commerce:

1. **Estoque descontado em dobro** quando um pedido chegava duas vezes ao sistema.
2. **Frete calculado com o peso errado**, porque a cotação usava o produto pai em vez da variação comprada.

Aqui os dois estão resolvidos desde a modelagem, com testes automatizados para cada regra.

## Parte de um e-commerce em microsserviços

Este é o serviço de estoque e frete. A [API de Pedidos em Java + Spring Boot](https://github.com/Luisin07/pedidos-api) usa estas rotas para cotar o frete, criar o pedido baixando o estoque e cancelar o pedido devolvendo o estoque, repassando a mesma `Idempotency-Key` de ponta a ponta.

## Funcionalidades

- **Autenticação por token** com Laravel Sanctum (cadastro, login, logout)
- **Produtos com variações**, cada uma com SKU, preço, peso e estoque próprios
- **Pedidos com baixa de estoque segura**
  - transação: se um item falhar, nada é gravado
  - trava de linha (`lockForUpdate`) para pedidos simultâneos
  - chave de idempotência (`Idempotency-Key`) para nunca descontar duas vezes
- **Cancelamento idempotente**: devolve o estoque uma única vez, mesmo que a rota seja chamada várias vezes
- **Cotação de frete pelo peso de cada variação**, com consulta de CEP na [ViaCEP](https://viacep.com.br), peso mínimo cobrado e tabela por região
- **20 testes automatizados** rodando no GitHub Actions a cada push

## Endpoints

| Método | Rota | Autenticação | Descrição |
| --- | --- | --- | --- |
| POST | `/api/register` | — | Cria usuário e devolve token |
| POST | `/api/login` | — | Login e devolve token |
| POST | `/api/logout` | Token | Revoga o token atual |
| GET | `/api/products` | — | Lista produtos com variações |
| GET | `/api/products/{id}` | — | Detalha um produto |
| POST | `/api/products` | Token | Cria produto com variações |
| PUT | `/api/products/{id}` | Token | Atualiza produto |
| DELETE | `/api/products/{id}` | Token | Remove produto |
| POST | `/api/freight/quote` | — | Cota frete por CEP e itens |
| GET | `/api/orders` | Token | Lista pedidos do usuário |
| POST | `/api/orders` | Token + `Idempotency-Key` | Cria pedido e baixa estoque |
| POST | `/api/orders/{id}/cancel` | Token | Cancela o pedido e devolve o estoque (idempotente) |

### Exemplo: criar pedido

```http
POST /api/orders
Authorization: Bearer {token}
Idempotency-Key: pedido-7f3a
Content-Type: application/json

{ "items": [ { "variant_id": 2, "quantity": 3 } ] }
```

Enviar a mesma requisição de novo com a mesma `Idempotency-Key` devolve o pedido já criado (HTTP 200) sem descontar o estoque outra vez.

## Decisões técnicas

- **Regras de negócio em services** (`OrderService`, `FreightService`), deixando os controllers só com entrada e resposta.
- **Idempotência em duas camadas**: busca prévia pela chave e índice único `(user_id, idempotency_key)` no banco, que barra duas requisições que chegam ao mesmo tempo.
- **Travas sempre na mesma ordem** (`orderBy('id')`) para evitar deadlock entre pedidos.
- **Cancelamento idempotente com trava**: o pedido é travado com `lockForUpdate` e, se já estiver cancelado, a rota responde 200 sem devolver estoque de novo. Pedido de outro usuário responde 404.
- **Preço gravado no item do pedido**, para o histórico não mudar quando o produto mudar de preço.
- **Erros com o status certo**: 422 para dado inválido ou CEP inexistente, 401 sem token, 400 sem chave de idempotência, 503 quando a ViaCEP está fora do ar.
- **APIs externas simuladas nos testes** com `Http::fake()`, sem depender de internet.

## Limitações conhecidas

- O `lockForUpdate` só trava linhas de verdade em MySQL ou PostgreSQL. No SQLite, usado aqui para facilitar a execução, o banco inteiro é travado na escrita.
- A tabela de frete é simplificada para demonstrar a regra. Em produção, o valor viria de uma transportadora (Melhor Envio, Correios).

## Como rodar

Requisitos: PHP 8.5 e Composer.

```bash
git clone https://github.com/Luisin07/estoque-frete-api.git
cd estoque-frete-api
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan serve
```

Testes:

```bash
php artisan test
```

## Autor

**Luis Otávio Santini Feitosa**: estudante de Ciência da Computação na FIAP
[LinkedIn](https://www.linkedin.com/in/luis-santini) · [GitHub](https://github.com/Luisin07)
