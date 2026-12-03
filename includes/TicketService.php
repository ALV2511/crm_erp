<?php
declare(strict_types=1);

class TicketService
{
    private const TRANSICOES = [
        'aberto' => ['em_andamento', 'resolvido'],
        'em_andamento' => ['resolvido'],
        'resolvido' => [],
    ];

    private const TIPOS_APROVAVEIS = ['troca', 'reembolso'];

    public function __construct(private PDO $pdo)
    {
    }

    public static function transicoesDe(string $status): array
    {
        return self::TRANSICOES[$status] ?? [];
    }

    public function buscar(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT t.*, c.nome AS cliente_nome, c.email AS cliente_email, c.telefone AS cliente_telefone,
                    v.valor_total, v.created_at AS venda_data, f.nome AS atendente_nome
               FROM tickets t
               JOIN clientes c ON c.id = t.cliente_id
               JOIN vendas v ON v.id = t.venda_id
          LEFT JOIN funcionarios f ON f.id = t.atendente_id
              WHERE t.id = :id');
        $stmt->execute([':id' => $id]);
        return $stmt->fetch() ?: null;
    }

    public function abrirTicket(int $clienteId, int $vendaId, string $tipo, string $descricao): int
    {
        if (!array_key_exists($tipo, TIPOS_SUPORTE)) {
            throw new DomainException('Selecione um motivo válido.');
        }
        $descricao = trim($descricao);
        if (!texto_valido($descricao, 10, 2000)) {
            throw new DomainException('Descreva o problema com 10 a 2000 caracteres.');
        }

        $stmt = $this->pdo->prepare('SELECT id, codigo_fiscal FROM vendas WHERE id = :id AND cliente_id = :c');
        $stmt->execute([':id' => $vendaId, ':c' => $clienteId]);
        $venda = $stmt->fetch();
        if (!$venda) {
            throw new DomainException('Compra não encontrada.');
        }

        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM tickets WHERE venda_id = :id');
        $stmt->execute([':id' => $vendaId]);
        if ((int) $stmt->fetchColumn() > 0) {
            throw new DomainException('Esta compra já possui um ticket. Acompanhe pelo chat do ticket existente.');
        }

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare(
                "INSERT INTO tickets (cliente_id, venda_id, codigo_fiscal, tipo_suporte, status_suporte, descricao)
                 VALUES (:c, :v, :cf, :t, 'aberto', :d)");
            $stmt->execute([':c' => $clienteId, ':v' => $vendaId, ':cf' => $venda['codigo_fiscal'], ':t' => $tipo, ':d' => $descricao]);
            $ticketId = (int) $this->pdo->lastInsertId();

            $this->inserirMensagem($ticketId, 'cliente', $clienteId, $descricao);

            if ($tipo === 'atraso_entrega') {
                registrar_evento($this->pdo, 'logistica', 'consulta_status_entrega', $ticketId, [
                    'ticket_id' => $ticketId, 'codigo_pedido' => $venda['codigo_fiscal'], 'cliente_id' => $clienteId,
                ]);
            }
            $this->pdo->commit();
        } catch (PDOException $e) {
            $this->pdo->rollBack();
            if ($e->getCode() === '23000') {
                throw new DomainException('Esta compra já possui um ticket.');
            }
            throw $e;
        }
        return $ticketId;
    }

    public function listarMensagens(int $ticketId, int $aposId = 0): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, remetente_tipo, mensagem, created_at FROM mensagens_ticket
              WHERE ticket_id = :t AND id > :a ORDER BY id LIMIT 200');
        $stmt->execute([':t' => $ticketId, ':a' => $aposId]);
        return $stmt->fetchAll();
    }

    public function registrarMensagem(int $ticketId, string $remetenteTipo, int $remetenteId, string $mensagem): int
    {
        $mensagem = trim($mensagem);
        if (!texto_valido($mensagem, 1, 2000)) {
            throw new DomainException('Mensagem inválida: use de 1 a 2000 caracteres de texto.');
        }
        $ticket = $this->buscar($ticketId);
        if (!$ticket) {
            throw new DomainException('Ticket não encontrado.');
        }
        if ($ticket['status_suporte'] === 'resolvido') {
            throw new DomainException('Este ticket já foi resolvido.');
        }

        $this->pdo->beginTransaction();
        try {
            $id = $this->inserirMensagem($ticketId, $remetenteTipo, $remetenteId, $mensagem);
            if ($remetenteTipo === 'atendente' && $ticket['status_suporte'] === 'aberto') {
                $this->atualizarStatus($ticketId, 'em_andamento', $remetenteId);
            }
            $this->pdo->commit();
            return $id;
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    public function atualizarStatus(int $ticketId, string $novoStatus, int $atendenteId): bool
    {
        $stmt = $this->pdo->prepare('SELECT status_suporte FROM tickets WHERE id = :id');
        $stmt->execute([':id' => $ticketId]);
        $atual = $stmt->fetchColumn();
        if ($atual === false || !in_array($novoStatus, self::transicoesDe((string) $atual), true)) {
            return false;
        }
        $stmt = $this->pdo->prepare(
            'UPDATE tickets SET status_suporte = :novo, atendente_id = COALESCE(atendente_id, :a)
              WHERE id = :id AND status_suporte = :atual');
        $stmt->execute([':novo' => $novoStatus, ':a' => $atendenteId, ':id' => $ticketId, ':atual' => $atual]);
        return $stmt->rowCount() > 0;
    }

    public function aprovar(int $ticketId, int $atendenteId): void
    {
        $ticket = $this->buscar($ticketId);
        if (!$ticket || !in_array($ticket['tipo_suporte'], self::TIPOS_APROVAVEIS, true)) {
            throw new DomainException('Apenas tickets de troca ou reembolso podem ser aprovados.');
        }
        if ((int) $ticket['aprovado'] === 1) {
            throw new DomainException('Este ticket já foi aprovado.');
        }

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare('UPDATE tickets SET aprovado = 1, atendente_id = COALESCE(atendente_id, :a) WHERE id = :id AND aprovado = 0');
            $stmt->execute([':a' => $atendenteId, ':id' => $ticketId]);
            if ($stmt->rowCount() === 0) {
                throw new DomainException('Este ticket já foi aprovado.');
            }

            $payload = [
                'ticket_id' => $ticketId,
                'venda_id' => (int) $ticket['venda_id'],
                'codigo_fiscal' => $ticket['codigo_fiscal'],
                'cliente_id' => (int) $ticket['cliente_id'],
                'valor' => (float) $ticket['valor_total'],
            ];
            if ($ticket['tipo_suporte'] === 'troca') {
                registrar_evento($this->pdo, 'estoque', 'troca_aprovada', $ticketId, $payload);
                $texto = 'Sua troca foi aprovada. O estoque já foi notificado.';
            } else {
                registrar_evento($this->pdo, 'estoque', 'devolucao_aprovada', $ticketId, $payload);
                registrar_evento($this->pdo, 'financeiro', 'estorno_solicitado', $ticketId, $payload);
                $texto = 'Seu reembolso foi aprovado. O estorno foi enviado ao financeiro.';
            }
            $this->inserirMensagem($ticketId, 'atendente', $atendenteId, $texto);
            if ($ticket['status_suporte'] === 'aberto') {
                $this->atualizarStatus($ticketId, 'em_andamento', $atendenteId);
            }
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    public function finalizarInativos(int $horas = 24): int
    {
        $stmt = $this->pdo->prepare(
            "UPDATE tickets SET status_suporte = 'resolvido'
              WHERE status_suporte = 'em_andamento' AND atualizado_em < (NOW() - INTERVAL :h HOUR)");
        $stmt->bindValue(':h', $horas, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->rowCount();
    }

    private function inserirMensagem(int $ticketId, string $tipo, int $remetenteId, string $mensagem): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO mensagens_ticket (ticket_id, remetente_tipo, remetente_id, mensagem) VALUES (:t, :r, :i, :m)');
        $stmt->execute([':t' => $ticketId, ':r' => $tipo, ':i' => $remetenteId, ':m' => $mensagem]);
        $id = (int) $this->pdo->lastInsertId();
        $this->pdo->prepare('UPDATE tickets SET atualizado_em = NOW() WHERE id = :id')->execute([':id' => $ticketId]);
        return $id;
    }
}
