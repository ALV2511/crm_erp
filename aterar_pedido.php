<?php

class TicketService
{
    private PDO $pdo;

    private const TRANSICOES = [
        'aberto' => ['em_andamento', 'resolvido'],
        'em_andamento' => ['resolvido'],
        'resolvido' => []
    ];

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function abrirTicket(int $idCliente, int $idVenda, string $codigoFiscal, string $tipoSuporte, string $descricao): int
    {
        $sql = "INSERT INTO tickets (id_cliente, id_venda, codigo_fiscal, tipo_suporte, status_suporte, descricao) 
                VALUES (:id_cliente, :id_venda, :codigo_fiscal, :tipo_suporte, 'aberto', :descricao)";
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':id_cliente' => $idCliente,
            ':id_venda' => $idVenda,
            ':codigo_fiscal' => $codigoFiscal,
            ':tipo_suporte' => $tipoSuporte,
            ':descricao' => $descricao
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function registrarMensagem(int $idTicket, string $remetenteTipo, int $idRemetente, string $mensagem): void
    {
        $this->pdo->beginTransaction();

        try {
            $sqlMsg = "INSERT INTO mensagens_ticket (id_ticket, remetente_tipo, id_remetente, mensagem) 
                       VALUES (:id_ticket, :remetente_tipo, :id_remetente, :mensagem)";
            
            $stmtMsg = $this->pdo->prepare($sqlMsg);
            $stmtMsg->execute([
                ':id_ticket' => $idTicket,
                ':remetente_tipo' => $remetenteTipo,
                ':id_remetente' => $idRemetente,
                ':mensagem' => $mensagem
            ]);

            if ($remetenteTipo === 'atendente') {
                $this->atualizarStatus($idTicket, 'em_andamento', $idRemetente);
            }

            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    public function finalizarTicket(int $idTicket): bool
    {
        return $this->atualizarStatus($idTicket, 'resolvido');
    }

    public function finalizarInativos(int $horasInatividade = 24): int
    {
        $sql = "UPDATE tickets 
                SET status_suporte = 'resolvido' 
                WHERE status_suporte = 'em_andamento' 
                  AND atualizado_em < DATE_SUB(NOW(), INTERVAL :horas HOUR)";
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':horas', $horasInatividade, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->rowCount();
    }

    public function atualizarStatus(int $idTicket, string $novoStatus, ?int $idAtendente = null): bool
    {
        $stmtBusca = $this->pdo->prepare("SELECT status_suporte FROM tickets WHERE id = :id");
        $stmtBusca->execute([':id' => $idTicket]);
        $ticket = $stmtBusca->fetch(PDO::FETCH_ASSOC);

        if (!$ticket) {
            return false;
        }

        $statusAtual = $ticket['status_suporte'];

        if (!in_array($novoStatus, self::TRANSICOES[$statusAtual] ?? [], true)) {
            return false;
        }

        if ($novoStatus === 'em_andamento' && $idAtendente !== null) {
            $sql = "UPDATE tickets 
                    SET status_suporte = :novo_status, id_atendente = COALESCE(id_atendente, :id_atendente) 
                    WHERE id = :id AND status_suporte = :status_atual";
            $params = [
                ':novo_status' => $novoStatus,
                ':id_atendente' => $idAtendente,
                ':id' => $idTicket,
                ':status_atual' => $statusAtual
            ];
        } else {
            $sql = "UPDATE tickets 
                    SET status_suporte = :novo_status 
                    WHERE id = :id AND status_suporte = :status_atual";
            $params = [
                ':novo_status' => $novoStatus,
                ':id' => $idTicket,
                ':status_atual' => $statusAtual
            ];
        }

        $stmtUpdate = $this->pdo->prepare($sql);
        $stmtUpdate->execute($params);

        return $stmtUpdate->rowCount() > 0;
    }
}
