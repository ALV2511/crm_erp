<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/TicketService.php';
require_once __DIR__ . '/includes/frontend.php';

ini_set('session.use_strict_mode', '1');
session_set_cookie_params([
    'httponly' => true,
    'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'samesite' => 'Lax',
]);
session_start();

header("Content-Security-Policy: default-src 'self'; script-src 'none'; object-src 'none'; base-uri 'self'; frame-ancestors 'none'");
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

$paginas = ['dashboard', 'tickets', 'ticket', 'clientes', 'integracoes', 'login'];
$pagina = (string) ($_GET['pagina'] ?? (web_user() ? 'dashboard' : 'login'));
if (!in_array($pagina, $paginas, true)) {
    $pagina = 'dashboard';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $acao = (string) ($_POST['acao'] ?? '');
    $retorno = (string) ($_POST['retorno'] ?? 'dashboard');
    if (!in_array($retorno, $paginas, true)) {
        $retorno = 'dashboard';
    }
    $ticketRetorno = filter_var($_POST['ticket_id'] ?? null, FILTER_VALIDATE_INT);
    $parametrosRetorno = match ($retorno) {
        'ticket' => $ticketRetorno ? ['id' => $ticketRetorno] : [],
        'login' => ['acesso' => ($_POST['tipo'] ?? '') === 'equipe' ? 'equipe' : 'cliente'],
        default => [],
    };

    try {
        web_verify_csrf();
        $pdo = $acao === 'login' ? null : db();

        if ($acao === 'login') {
            $tipo = (string) ($_POST['tipo'] ?? '');
            $email = mb_strtolower(trim((string) ($_POST['email'] ?? '')));
            $senha = (string) ($_POST['senha'] ?? '');
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $senha === '') {
                throw new DomainException('Informe um e-mail e uma senha válidos.');
            }

            if ($tipo === 'equipe') {
                $pdo = rh_db();
                $tabelaFuncionarios = rh_funcionarios_table();
                $stmt = $pdo->prepare("SELECT id, nome, email, senha, perfil FROM {$tabelaFuncionarios} WHERE email = :e AND ativo = 1");
            } elseif ($tipo === 'cliente') {
                $pdo = db();
                $stmt = $pdo->prepare('SELECT id, nome, email, senha FROM clientes WHERE email = :e');
            } else {
                throw new DomainException('Selecione o tipo de acesso.');
            }
            $stmt->execute([':e' => $email]);
            $conta = $stmt->fetch();
            if (!$conta || !password_verify($senha, $conta['senha'])) {
                throw new DomainException('E-mail ou senha incorretos.');
            }

            web_login([
                'id' => (int) $conta['id'],
                'nome' => $conta['nome'],
                'email' => $conta['email'],
                'tipo' => $tipo,
                'perfil' => $conta['perfil'] ?? null,
            ]);
            web_flash('Bem-vindo(a), ' . $conta['nome'] . '.');
            web_redirect();
        }

        if ($acao === 'cadastro_cliente') {
            $nome = trim((string) ($_POST['nome'] ?? ''));
            $telefone = trim((string) ($_POST['telefone'] ?? ''));
            $email = mb_strtolower(trim((string) ($_POST['email'] ?? '')));
            $cpf = so_digitos((string) ($_POST['cpf'] ?? ''));
            $senha = (string) ($_POST['senha'] ?? '');
            if (!texto_valido($nome, 3, 100)) {
                throw new DomainException('Informe um nome com 3 a 100 caracteres.');
            }
            if (strlen(so_digitos($telefone)) < 10 || strlen(so_digitos($telefone)) > 11) {
                throw new DomainException('Informe um telefone válido com DDD.');
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new DomainException('Informe um e-mail válido.');
            }
            if (!cpf_valido($cpf)) {
                throw new DomainException('Informe um CPF válido.');
            }
            if (strlen($senha) < 8) {
                throw new DomainException('A senha deve ter no mínimo 8 caracteres.');
            }
            try {
                $stmt = $pdo->prepare('INSERT INTO clientes (nome, telefone, email, cpf, senha) VALUES (:n, :t, :e, :c, :s)');
                $stmt->execute([
                    ':n' => $nome,
                    ':t' => $telefone,
                    ':e' => $email,
                    ':c' => $cpf,
                    ':s' => password_hash($senha, PASSWORD_DEFAULT),
                ]);
            } catch (PDOException $e) {
                if ($e->getCode() === '23000') {
                    throw new DomainException('Este e-mail ou CPF já está cadastrado.');
                }
                throw $e;
            }
            web_login([
                'id' => (int) $pdo->lastInsertId(),
                'nome' => $nome,
                'email' => $email,
                'tipo' => 'cliente',
                'perfil' => null,
            ]);
            web_flash('Cadastro realizado. Você já pode acompanhar suas compras e solicitações.');
            web_redirect();
        }

        if ($acao === 'sair') {
            $_SESSION = [];
            if (ini_get('session.use_cookies')) {
                $params = session_get_cookie_params();
                setcookie(session_name(), '', time() - 42000, [
                    'path' => $params['path'],
                    'domain' => $params['domain'],
                    'secure' => $params['secure'],
                    'httponly' => $params['httponly'],
                    'samesite' => $params['samesite'] ?? 'Lax',
                ]);
            }
            session_destroy();
            web_redirect('login');
        }

        $usuario = web_require_user();
        $servico = new TicketService($pdo);
        $ticketId = filter_var($_POST['ticket_id'] ?? null, FILTER_VALIDATE_INT);

        if ($acao === 'abrir_ticket') {
            if ($usuario['tipo'] !== 'cliente') {
                throw new DomainException('Somente clientes podem abrir uma solicitação de suporte.');
            }
            $id = $servico->abrirTicket(
                (int) $usuario['id'],
                (int) ($_POST['venda_id'] ?? 0),
                (string) ($_POST['tipo_suporte'] ?? ''),
                (string) ($_POST['descricao'] ?? '')
            );
            web_flash('Solicitação aberta. A equipe acompanhará seu caso por aqui.');
            web_redirect('ticket', ['id' => $id]);
        }

        if ($acao === 'mensagem') {
            if (!$ticketId) {
                throw new DomainException('Ticket não encontrado.');
            }
            $ticket = $servico->buscar($ticketId);
            if (!$ticket || ($usuario['tipo'] === 'cliente' && (int) $ticket['cliente_id'] !== (int) $usuario['id'])) {
                throw new DomainException('Ticket não encontrado.');
            }
            $servico->registrarMensagem(
                $ticketId,
                $usuario['tipo'] === 'cliente' ? 'cliente' : 'atendente',
                (int) $usuario['id'],
                (string) ($_POST['mensagem'] ?? '')
            );
            web_flash('Mensagem enviada.');
            web_redirect('ticket', ['id' => $ticketId]);
        }

        if ($acao === 'status_ticket') {
            if ($usuario['tipo'] !== 'equipe' || !$ticketId) {
                throw new DomainException('Ação não permitida.');
            }
            if (!$servico->atualizarStatus($ticketId, (string) ($_POST['status'] ?? ''), (int) $usuario['id'])) {
                throw new DomainException('Essa transição de status não está disponível.');
            }
            web_flash('Status do ticket atualizado.');
            web_redirect('ticket', ['id' => $ticketId]);
        }

        if ($acao === 'aprovar_ticket') {
            if ($usuario['tipo'] !== 'equipe' || !$ticketId) {
                throw new DomainException('Ação não permitida.');
            }
            $servico->aprovar($ticketId, (int) $usuario['id']);
            web_flash('Solicitação aprovada e áreas responsáveis notificadas.');
            web_redirect('ticket', ['id' => $ticketId]);
        }

        throw new DomainException('Ação não reconhecida.');
    } catch (DomainException $e) {
        web_flash($e->getMessage(), 'error');
    } catch (Throwable $e) {
        error_log((string) $e);
        web_flash('Não foi possível concluir a operação. Tente novamente.', 'error');
    }
    web_redirect($retorno, $parametrosRetorno);
}

$usuario = web_user();
$acessoLogin = (string) ($_GET['acesso'] ?? 'cliente');
if (!in_array($acessoLogin, ['cliente', 'equipe'], true)) {
    $acessoLogin = 'cliente';
}
if ($pagina === 'login' && $usuario) {
    web_redirect();
}
if ($pagina !== 'login' && !$usuario) {
    web_redirect('login');
}
if (in_array($pagina, ['clientes', 'integracoes'], true) && $usuario['tipo'] !== 'equipe') {
    web_redirect();
}

$pdo = $usuario ? db() : null;
$flash = web_take_flash();
$csrf = web_csrf_token();
$statusSelecionado = (string) ($_GET['status'] ?? '');
if (!array_key_exists($statusSelecionado, STATUS_SUPORTE)) {
    $statusSelecionado = '';
}

if ($usuario && $pagina === 'dashboard' && $usuario['tipo'] === 'equipe') {
    $porStatus = array_fill_keys(array_keys(STATUS_SUPORTE), 0);
    foreach ($pdo->query('SELECT status_suporte, COUNT(*) n FROM tickets GROUP BY status_suporte') as $linha) {
        $porStatus[$linha['status_suporte']] = (int) $linha['n'];
    }
    $tempoResposta = $pdo->query(
        "SELECT AVG(TIMESTAMPDIFF(MINUTE, t.created_at, p.primeira))
           FROM tickets t
           JOIN (SELECT ticket_id, MIN(created_at) primeira FROM mensagens_ticket
                  WHERE remetente_tipo = 'atendente' GROUP BY ticket_id) p ON p.ticket_id = t.id"
    )->fetchColumn();
    $vendas = $pdo->query(
        "SELECT COUNT(*) total,
                SUM(status_prospeccao = 'venda_realizada') realizadas,
                COALESCE(SUM(CASE WHEN status_prospeccao = 'venda_realizada' THEN valor_estimado END), 0) valor
           FROM vendas_crm"
    )->fetch();
    $ultimosTickets = $pdo->query(
        'SELECT t.id, t.tipo_suporte, t.status_suporte, t.created_at, c.nome cliente_nome
           FROM tickets t JOIN clientes c ON c.id = t.cliente_id
          ORDER BY t.atualizado_em DESC LIMIT 6'
    )->fetchAll();
} elseif ($usuario && $pagina === 'dashboard' && $usuario['tipo'] === 'cliente') {
    $stmt = $pdo->prepare(
        'SELECT v.id, v.codigo_fiscal, v.valor_total, v.created_at, t.id ticket_id
           FROM vendas v LEFT JOIN tickets t ON t.venda_id = v.id
          WHERE v.cliente_id = :c ORDER BY v.created_at DESC'
    );
    $stmt->execute([':c' => $usuario['id']]);
    $compras = $stmt->fetchAll();
    $stmt = $pdo->prepare(
        'SELECT id, codigo_fiscal, tipo_suporte, status_suporte, atualizado_em
           FROM tickets WHERE cliente_id = :c ORDER BY atualizado_em DESC'
    );
    $stmt->execute([':c' => $usuario['id']]);
    $ticketsCliente = $stmt->fetchAll();
} elseif ($usuario && $pagina === 'tickets') {
    if ($usuario['tipo'] === 'equipe') {
        $sql = 'SELECT t.id, t.codigo_fiscal, t.tipo_suporte, t.status_suporte, t.created_at, t.atualizado_em, c.nome cliente_nome
                  FROM tickets t JOIN clientes c ON c.id = t.cliente_id';
        $params = [];
        if ($statusSelecionado !== '') {
            $sql .= ' WHERE t.status_suporte = :s';
            $params[':s'] = $statusSelecionado;
        }
        $sql .= ' ORDER BY t.atualizado_em DESC LIMIT 100';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
    } else {
        $stmt = $pdo->prepare(
            'SELECT id, codigo_fiscal, tipo_suporte, status_suporte, created_at, atualizado_em
               FROM tickets WHERE cliente_id = :c ORDER BY atualizado_em DESC LIMIT 100'
        );
        $stmt->execute([':c' => $usuario['id']]);
    }
    $listaTickets = $stmt->fetchAll();
} elseif ($usuario && $pagina === 'ticket') {
    $ticketId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
    $ticket = $ticketId ? (new TicketService($pdo))->buscar($ticketId) : null;
    if (!$ticket || ($usuario['tipo'] === 'cliente' && (int) $ticket['cliente_id'] !== (int) $usuario['id'])) {
        http_response_code(404);
        $ticket = null;
    } else {
        $mensagens = (new TicketService($pdo))->listarMensagens((int) $ticket['id']);
        $transicoes = $usuario['tipo'] === 'equipe'
            ? TicketService::transicoesDe($ticket['status_suporte'])
            : [];
    }
} elseif ($usuario && $pagina === 'clientes') {
    $buscaCliente = trim((string) ($_GET['q'] ?? ''));
    $clienteEncontrado = null;
    if ($buscaCliente !== '') {
        if (ctype_digit($buscaCliente) && strlen($buscaCliente) < 11) {
            $stmt = $pdo->prepare('SELECT id, nome, telefone, email, cpf, created_at FROM clientes WHERE id = :v');
            $stmt->execute([':v' => (int) $buscaCliente]);
        } else {
            $stmt = $pdo->prepare('SELECT id, nome, telefone, email, cpf, created_at FROM clientes WHERE cpf = :v');
            $stmt->execute([':v' => so_digitos($buscaCliente)]);
        }
        $clienteEncontrado = $stmt->fetch() ?: null;
    }
} elseif ($usuario && $pagina === 'integracoes') {
    $squad = (string) ($_GET['squad'] ?? 'estoque');
    $squads = ['estoque', 'financeiro', 'pdv', 'logistica'];
    if (!in_array($squad, $squads, true)) {
        $squad = 'estoque';
    }
    $apos = max(0, (int) ($_GET['apos'] ?? 0));
    $stmt = $pdo->prepare(
        'SELECT id, tipo, referencia_id, payload, created_at
           FROM eventos_integracao WHERE squad_destino = :s AND id > :a ORDER BY id LIMIT 100'
    );
    $stmt->execute([':s' => $squad, ':a' => $apos]);
    $eventos = $stmt->fetchAll();
}

function web_status_label(string $status): string
{
    return STATUS_SUPORTE[$status] ?? $status;
}

function web_tipo_label(string $tipo): string
{
    return TIPOS_SUPORTE[$tipo] ?? $tipo;
}
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $pagina === 'login' ? 'Acessar' : 'Central CRM' ?> · Vértice</title>
    <link rel="stylesheet" href="assets/app.css">
</head>
<body>
<?php if ($pagina === 'login'): ?>
    <main class="auth-layout">
        <section class="auth-intro">
            <a class="brand brand-light" href="index.php"><span class="brand-mark">v</span><span>vértice<small>relacionamento inteligente</small></span></a>
            <div class="auth-message">
                <span class="eyebrow">CRM · CENTRAL DE RELACIONAMENTO</span>
                <h1>Boas conversas criam grandes relações.</h1>
                <p>Um espaço simples para cuidar de cada cliente, acompanhar solicitações e manter tudo em movimento.</p>
            </div>
            <span class="auth-footnote">Atendimento mais próximo. Operação mais conectada.</span>
        </section>
        <section class="auth-panel">
            <div class="auth-card">
                <a class="brand brand-mobile" href="index.php"><span class="brand-mark">v</span><span>vértice<small>relacionamento inteligente</small></span></a>
                <?php if ($flash): ?><div class="alert alert-<?= web_escape($flash['type']) ?>" role="status"><?= web_escape($flash['message']) ?></div><?php endif; ?>
                <span class="eyebrow"><?= $acessoLogin === 'equipe' ? 'ACESSO DA EQUIPE' : 'BEM-VINDO(A)' ?></span>
                <h2><?= $acessoLogin === 'equipe' ? 'Acesso de funcionário' : 'Acesse sua conta' ?></h2>
                <p class="muted"><?= $acessoLogin === 'equipe' ? 'Use o e-mail e a senha fornecidos pelo RH.' : 'Entre na central como cliente ou funcionário.' ?></p>
                <form method="post" class="form-stack">
                    <input type="hidden" name="csrf_token" value="<?= web_escape($csrf) ?>">
                    <input type="hidden" name="acao" value="login">
                    <input type="hidden" name="tipo" value="<?= $acessoLogin === 'equipe' ? 'equipe' : 'cliente' ?>">
                    <input type="hidden" name="retorno" value="login">
                    <label>E-mail
                        <input type="email" name="email" autocomplete="username" required>
                    </label>
                    <label>Senha
                        <input type="password" name="senha" autocomplete="current-password" required>
                    </label>
                    <button class="button button-primary button-wide" type="submit"><?= $acessoLogin === 'equipe' ? 'Entrar como funcionário' : 'Entrar na central' ?> <span aria-hidden="true">→</span></button>
                </form>
                <?php if ($acessoLogin === 'equipe'): ?>
                    <a class="button button-secondary button-wide auth-switch" href="<?= web_escape(web_url('login')) ?>">Acessar como cliente</a>
                <?php else: ?>
                    <a class="button button-secondary button-wide auth-switch" href="<?= web_escape(web_url('login', ['acesso' => 'equipe'])) ?>">Acesso de funcionário <span aria-hidden="true">→</span></a>
                    <div class="auth-divider"><span>AINDA NÃO TEM CONTA?</span></div>
                    <h3>Crie seu acesso de cliente</h3>
                    <form method="post" class="form-stack compact">
                        <input type="hidden" name="csrf_token" value="<?= web_escape($csrf) ?>">
                        <input type="hidden" name="acao" value="cadastro_cliente">
                        <label>Nome completo<input name="nome" minlength="3" maxlength="100" autocomplete="name" required></label>
                        <div class="form-row">
                            <label>CPF<input name="cpf" inputmode="numeric" autocomplete="off" required></label>
                            <label>Telefone<input name="telefone" type="tel" autocomplete="tel" required></label>
                        </div>
                        <label>E-mail<input type="email" name="email" autocomplete="email" required></label>
                        <label>Senha <span class="label-hint">mínimo 8 caracteres</span><input type="password" name="senha" minlength="8" autocomplete="new-password" required></label>
                        <button class="button button-secondary button-wide" type="submit">Criar conta</button>
                    </form>
                <?php endif; ?>
            </div>
        </section>
    </main>
<?php else: ?>
    <div class="app-shell">
        <aside class="sidebar">
            <a class="brand" href="<?= web_escape(web_url()) ?>"><span class="brand-mark">v</span><span>vértice<small>central de relacionamento</small></span></a>
            <div class="workspace-label">ESPAÇO DE TRABALHO</div>
            <nav class="main-nav" aria-label="Navegação principal">
                <a class="<?= $pagina === 'dashboard' ? 'active' : '' ?>" href="<?= web_escape(web_url('dashboard')) ?>"><span class="nav-icon">⌂</span>Visão geral</a>
                <a class="<?= in_array($pagina, ['tickets', 'ticket'], true) ? 'active' : '' ?>" href="<?= web_escape(web_url('tickets')) ?>"><span class="nav-icon">▤</span><?= $usuario['tipo'] === 'equipe' ? 'Solicitações' : 'Meus tickets' ?></a>
                <?php if ($usuario['tipo'] === 'equipe'): ?>
                    <a class="<?= $pagina === 'clientes' ? 'active' : '' ?>" href="<?= web_escape(web_url('clientes')) ?>"><span class="nav-icon">♧</span>Clientes</a>
                    <a class="<?= $pagina === 'integracoes' ? 'active' : '' ?>" href="<?= web_escape(web_url('integracoes')) ?>"><span class="nav-icon">⇄</span>Integrações</a>
                <?php endif; ?>
            </nav>
            <div class="sidebar-bottom">
                <div class="help-card"><span class="help-icon">✳</span><strong>Estamos por perto</strong><p>Precisa de ajuda? Abra uma solicitação e acompanhe por aqui.</p></div>
                <div class="profile">
                    <div class="avatar"><?= web_escape(mb_strtoupper(mb_substr($usuario['nome'], 0, 1))) ?></div>
                    <div class="profile-info"><strong><?= web_escape($usuario['nome']) ?></strong><span><?= $usuario['tipo'] === 'equipe' ? web_escape($usuario['perfil']) : 'Cliente' ?></span></div>
                    <form method="post" class="logout-form">
                        <input type="hidden" name="csrf_token" value="<?= web_escape($csrf) ?>">
                        <input type="hidden" name="acao" value="sair">
                        <button class="icon-button" type="submit" aria-label="Sair da conta" title="Sair">↗</button>
                    </form>
                </div>
            </div>
        </aside>
        <main class="main-area">
            <header class="topbar"><div><span class="topbar-overline">ÁREA <?= $usuario['tipo'] === 'equipe' ? 'DA EQUIPE' : 'DO CLIENTE' ?></span><span class="topbar-title">Olá, <?= web_escape(explode(' ', $usuario['nome'])[0]) ?></span></div><div class="topbar-date"><?= web_escape(date('d/m/Y')) ?></div></header>
            <div class="content">
                <?php if ($flash): ?><div class="alert alert-<?= web_escape($flash['type']) ?>" role="status"><?= web_escape($flash['message']) ?></div><?php endif; ?>

                <?php if ($pagina === 'dashboard' && $usuario['tipo'] === 'equipe'): ?>
                    <section class="page-heading"><div><span class="eyebrow">ACOMPANHAMENTO EM TEMPO REAL</span><h1>Visão geral</h1><p>Um panorama do relacionamento com seus clientes.</p></div><a class="button button-primary" href="<?= web_escape(web_url('tickets', ['status' => 'aberto'])) ?>">Ver solicitações abertas <span aria-hidden="true">→</span></a></section>
                    <section class="metric-grid" aria-label="Indicadores do CRM">
                        <article class="metric-card"><div class="metric-label">Tickets abertos <span class="metric-symbol symbol-coral">◷</span></div><strong><?= (int) $porStatus['aberto'] ?></strong><span class="metric-caption">Aguardando atendimento</span></article>
                        <article class="metric-card"><div class="metric-label">Em andamento <span class="metric-symbol symbol-blue">↗</span></div><strong><?= (int) $porStatus['em_andamento'] ?></strong><span class="metric-caption">Sendo acompanhados</span></article>
                        <article class="metric-card"><div class="metric-label">Resolvidos <span class="metric-symbol symbol-green">✓</span></div><strong><?= (int) $porStatus['resolvido'] ?></strong><span class="metric-caption">Atendimentos concluídos</span></article>
                        <article class="metric-card"><div class="metric-label">Conversão de vendas <span class="metric-symbol symbol-violet">↗</span></div><strong><?= (int) $vendas['total'] ? number_format((int) $vendas['realizadas'] / (int) $vendas['total'] * 100, 1, ',', '.') : '0,0' ?><small>%</small></strong><span class="metric-caption"><?= (int) $vendas['realizadas'] ?> de <?= (int) $vendas['total'] ?> prospecções</span></article>
                    </section>
                    <section class="metric-grid metric-grid-secondary">
                        <article class="metric-card metric-card-horizontal"><div><div class="metric-label">Tempo médio até primeira resposta</div><strong><?= $tempoResposta !== null ? number_format((float) $tempoResposta / 60, 1, ',', '.') . ' h' : '—' ?></strong></div><span class="metric-symbol symbol-blue">◷</span></article>
                        <article class="metric-card metric-card-horizontal"><div><div class="metric-label">Valor em vendas realizadas</div><strong>R$ <?= number_format((float) $vendas['valor'], 2, ',', '.') ?></strong></div><span class="metric-symbol symbol-green">R$</span></article>
                    </section>
                    <section class="panel">
                        <div class="panel-heading"><div><h2>Solicitações recentes</h2><p>Últimos tickets atualizados pela equipe e pelos clientes.</p></div><a class="text-link" href="<?= web_escape(web_url('tickets')) ?>">Ver todas <span aria-hidden="true">→</span></a></div>
                        <?php if (!$ultimosTickets): ?><div class="empty-state"><span class="empty-icon">▤</span><strong>Nenhuma solicitação por enquanto</strong><p>Quando um cliente abrir um ticket, ele aparecerá aqui.</p></div>
                        <?php else: ?><div class="table-wrap"><table><thead><tr><th>Solicitação</th><th>Cliente</th><th>Motivo</th><th>Status</th><th>Atualizado</th><th></th></tr></thead><tbody>
                            <?php foreach ($ultimosTickets as $item): ?><tr><td class="table-primary">#<?= (int) $item['id'] ?></td><td><?= web_escape($item['cliente_nome']) ?></td><td><?= web_escape(web_tipo_label($item['tipo_suporte'])) ?></td><td><span class="status status-<?= web_escape($item['status_suporte']) ?>"><?= web_escape(web_status_label($item['status_suporte'])) ?></span></td><td><?= web_escape(date('d/m/Y', strtotime($item['created_at']))) ?></td><td><a class="row-link" href="<?= web_escape(web_url('ticket', ['id' => $item['id']])) ?>">Abrir →</a></td></tr><?php endforeach; ?>
                        </tbody></table></div><?php endif; ?>
                    </section>

                <?php elseif ($pagina === 'dashboard'): ?>
                    <section class="page-heading"><div><span class="eyebrow">SEU ESPAÇO</span><h1>Olá, <?= web_escape($usuario['nome']) ?>!</h1><p>Consulte suas compras, abra uma solicitação ou continue uma conversa.</p></div><a class="button button-primary" href="#nova-solicitacao">Nova solicitação <span aria-hidden="true">＋</span></a></section>
                    <section class="customer-summary">
                        <div class="summary-copy"><span class="eyebrow">ESTAMOS AQUI PARA AJUDAR</span><h2>Conte com a gente.</h2><p>Escolha uma compra para iniciar seu atendimento. Você pode acompanhar todas as respostas nesta central.</p></div>
                        <div class="summary-decoration" aria-hidden="true"><span>✳</span><i></i><i></i></div>
                    </section>
                    <section class="two-column">
                        <div class="panel">
                            <div class="panel-heading"><div><h2>Suas solicitações</h2><p>Acompanhe o andamento dos seus atendimentos.</p></div><a class="text-link" href="<?= web_escape(web_url('tickets')) ?>">Ver todas →</a></div>
                            <?php if (!$ticketsCliente): ?><div class="empty-state"><span class="empty-icon">♡</span><strong>Você ainda não tem solicitações</strong><p>Se precisar de ajuda, estamos a um clique de distância.</p></div>
                            <?php else: ?><div class="ticket-list"><?php foreach (array_slice($ticketsCliente, 0, 4) as $item): ?><a class="ticket-list-item" href="<?= web_escape(web_url('ticket', ['id' => $item['id']])) ?>"><span class="ticket-list-icon">▤</span><span class="ticket-list-copy"><strong>Solicitação #<?= (int) $item['id'] ?> · <?= web_escape(web_tipo_label($item['tipo_suporte'])) ?></strong><small>Compra <?= web_escape($item['codigo_fiscal']) ?> · <?= web_escape(date('d/m/Y', strtotime($item['atualizado_em']))) ?></small></span><span class="status status-<?= web_escape($item['status_suporte']) ?>"><?= web_escape(web_status_label($item['status_suporte'])) ?></span></a><?php endforeach; ?></div><?php endif; ?>
                        </div>
                        <div class="panel" id="nova-solicitacao">
                            <div class="panel-heading"><div><h2>Precisa de ajuda?</h2><p>Selecione uma compra e conte o que aconteceu.</p></div></div>
                            <?php $comprasDisponiveis = array_values(array_filter($compras, static fn(array $compra): bool => $compra['ticket_id'] === null)); ?>
                            <?php if (!$comprasDisponiveis): ?><div class="empty-state"><span class="empty-icon">✓</span><strong><?= $compras ? 'Todas as compras já têm um ticket' : 'Nenhuma compra encontrada' ?></strong><p><?= $compras ? 'Você pode continuar a conversa nos tickets existentes.' : 'Suas compras aparecerão aqui quando estiverem disponíveis.' ?></p></div>
                            <?php else: ?><form method="post" class="form-stack">
                                <input type="hidden" name="csrf_token" value="<?= web_escape($csrf) ?>"><input type="hidden" name="acao" value="abrir_ticket"><input type="hidden" name="retorno" value="dashboard">
                                <label>Compra
                                    <select name="venda_id" required><option value="">Escolha uma compra</option><?php foreach ($comprasDisponiveis as $compra): ?><option value="<?= (int) $compra['id'] ?>"><?= web_escape($compra['codigo_fiscal']) ?> · R$ <?= number_format((float) $compra['valor_total'], 2, ',', '.') ?></option><?php endforeach; ?></select>
                                </label>
                                <label>Como podemos ajudar?
                                    <select name="tipo_suporte" required><option value="">Selecione o motivo</option><?php foreach (TIPOS_SUPORTE as $chave => $rotulo): ?><option value="<?= web_escape($chave) ?>"><?= web_escape($rotulo) ?></option><?php endforeach; ?></select>
                                </label>
                                <label>Conte o que aconteceu<textarea name="descricao" rows="4" minlength="10" maxlength="2000" placeholder="Descreva sua solicitação (de 10 a 2000 caracteres)" required></textarea></label>
                                <button class="button button-primary button-wide" type="submit">Enviar solicitação <span aria-hidden="true">→</span></button>
                                <p class="form-footnote">Cada compra pode ter uma solicitação de suporte.</p>
                            </form><?php endif; ?>
                        </div>
                    </section>
                    <section class="panel">
                        <div class="panel-heading"><div><h2>Compras recentes</h2><p>Compras vinculadas ao seu cadastro.</p></div></div>
                        <?php if (!$compras): ?><div class="empty-state compact-empty"><strong>Nenhuma compra encontrada</strong></div>
                        <?php else: ?><div class="table-wrap"><table><thead><tr><th>Código fiscal</th><th>Data da compra</th><th>Valor</th><th>Atendimento</th></tr></thead><tbody><?php foreach (array_slice($compras, 0, 8) as $compra): ?><tr><td class="table-primary"><?= web_escape($compra['codigo_fiscal']) ?></td><td><?= web_escape(date('d/m/Y', strtotime($compra['created_at']))) ?></td><td>R$ <?= number_format((float) $compra['valor_total'], 2, ',', '.') ?></td><td><?php if ($compra['ticket_id']): ?><a class="row-link" href="<?= web_escape(web_url('ticket', ['id' => $compra['ticket_id']])) ?>">Acompanhar #<?= (int) $compra['ticket_id'] ?></a><?php else: ?><span class="muted">Sem solicitação</span><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
                    </section>

                <?php elseif ($pagina === 'tickets'): ?>
                    <section class="page-heading"><div><span class="eyebrow">ATENDIMENTO</span><h1><?= $usuario['tipo'] === 'equipe' ? 'Solicitações' : 'Meus tickets' ?></h1><p><?= $usuario['tipo'] === 'equipe' ? 'Acompanhe e organize os atendimentos dos clientes.' : 'Todas as conversas e atualizações das suas solicitações.' ?></p></div><?php if ($usuario['tipo'] === 'cliente'): ?><a class="button button-primary" href="<?= web_escape(web_url('dashboard')) ?>#nova-solicitacao">Nova solicitação <span aria-hidden="true">＋</span></a><?php endif; ?></section>
                    <?php if ($usuario['tipo'] === 'equipe'): ?><div class="filter-row"><span>Filtrar por status</span><a class="<?= $statusSelecionado === '' ? 'filter-active' : '' ?>" href="<?= web_escape(web_url('tickets')) ?>">Todos</a><?php foreach (STATUS_SUPORTE as $chave => $rotulo): ?><a class="<?= $statusSelecionado === $chave ? 'filter-active' : '' ?>" href="<?= web_escape(web_url('tickets', ['status' => $chave])) ?>"><?= web_escape($rotulo) ?></a><?php endforeach; ?></div><?php endif; ?>
                    <section class="panel">
                        <?php if (!$listaTickets): ?><div class="empty-state"><span class="empty-icon">▤</span><strong>Nenhuma solicitação encontrada</strong><p><?= $usuario['tipo'] === 'equipe' ? 'Tente outro filtro ou aguarde novos tickets.' : 'Se precisar de ajuda, abra uma solicitação pela visão geral.' ?></p></div>
                        <?php else: ?><div class="table-wrap"><table><thead><tr><th>Ticket</th><?php if ($usuario['tipo'] === 'equipe'): ?><th>Cliente</th><?php endif; ?><th>Compra</th><th>Motivo</th><th>Status</th><th>Atualizado</th><th></th></tr></thead><tbody><?php foreach ($listaTickets as $item): ?><tr><td class="table-primary">#<?= (int) $item['id'] ?></td><?php if ($usuario['tipo'] === 'equipe'): ?><td><?= web_escape($item['cliente_nome']) ?></td><?php endif; ?><td><?= web_escape($item['codigo_fiscal']) ?></td><td><?= web_escape(web_tipo_label($item['tipo_suporte'])) ?></td><td><span class="status status-<?= web_escape($item['status_suporte']) ?>"><?= web_escape(web_status_label($item['status_suporte'])) ?></span></td><td><?= web_escape(date('d/m/Y H:i', strtotime($item['atualizado_em']))) ?></td><td><a class="row-link" href="<?= web_escape(web_url('ticket', ['id' => $item['id']])) ?>">Abrir →</a></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
                    </section>

                <?php elseif ($pagina === 'ticket'): ?>
                    <?php if (!$ticket): ?><section class="panel"><div class="empty-state"><span class="empty-icon">?</span><strong>Solicitação não encontrada</strong><p>Ela pode ter sido removida ou não pertence à sua conta.</p><a class="button button-secondary" href="<?= web_escape(web_url('tickets')) ?>">Voltar para solicitações</a></div></section>
                    <?php else: ?>
                        <a class="back-link" href="<?= web_escape(web_url('tickets')) ?>">← Voltar para solicitações</a>
                        <section class="page-heading ticket-heading"><div><span class="eyebrow">DETALHES DO ATENDIMENTO</span><h1>Solicitação #<?= (int) $ticket['id'] ?></h1><p>Compra <?= web_escape($ticket['codigo_fiscal']) ?> · <?= web_escape(web_tipo_label($ticket['tipo_suporte'])) ?></p></div><span class="status status-<?= web_escape($ticket['status_suporte']) ?> status-large"><?= web_escape(web_status_label($ticket['status_suporte'])) ?></span></section>
                        <section class="ticket-facts">
                            <?php if ($usuario['tipo'] === 'equipe'): ?><article><span>CLIENTE</span><strong><?= web_escape($ticket['cliente_nome']) ?></strong><small><?= web_escape($ticket['cliente_email']) ?> · <?= web_escape($ticket['cliente_telefone']) ?></small></article><?php endif; ?>
                            <article><span>VALOR DA COMPRA</span><strong>R$ <?= number_format((float) $ticket['valor_total'], 2, ',', '.') ?></strong><small>Realizada em <?= web_escape(date('d/m/Y', strtotime($ticket['venda_data']))) ?></small></article>
                            <article><span>RESPONSÁVEL</span><strong><?= web_escape($ticket['atendente_nome'] ?: 'Aguardando atendimento') ?></strong><small>Aberto em <?= web_escape(date('d/m/Y H:i', strtotime($ticket['created_at']))) ?></small></article>
                        </section>
                        <section class="ticket-layout">
                            <div class="panel conversation-panel">
                                <div class="panel-heading"><div><h2>Conversa</h2><p>Mensagens deste atendimento, em ordem cronológica.</p></div></div>
                                <div class="conversation">
                                    <?php foreach ($mensagens as $mensagem): $minhaMensagem = ($usuario['tipo'] === 'cliente' && $mensagem['remetente_tipo'] === 'cliente') || ($usuario['tipo'] === 'equipe' && $mensagem['remetente_tipo'] === 'atendente'); ?>
                                        <article class="message <?= $minhaMensagem ? 'message-own' : '' ?>"><div class="message-meta"><strong><?= $mensagem['remetente_tipo'] === 'cliente' ? ($usuario['tipo'] === 'cliente' ? 'Você' : web_escape($ticket['cliente_nome'])) : ($usuario['tipo'] === 'equipe' ? 'Você · Atendimento' : 'Equipe de atendimento') ?></strong><time datetime="<?= web_escape(date('c', strtotime($mensagem['created_at']))) ?>"><?= web_escape(date('d/m/Y H:i', strtotime($mensagem['created_at']))) ?></time></div><p><?= nl2br(web_escape($mensagem['mensagem'])) ?></p></article>
                                    <?php endforeach; ?>
                                </div>
                                <?php if ($ticket['status_suporte'] !== 'resolvido'): ?><form method="post" class="reply-form"><input type="hidden" name="csrf_token" value="<?= web_escape($csrf) ?>"><input type="hidden" name="acao" value="mensagem"><input type="hidden" name="retorno" value="ticket"><input type="hidden" name="ticket_id" value="<?= (int) $ticket['id'] ?>"><label for="mensagem">Escreva uma mensagem</label><textarea id="mensagem" name="mensagem" rows="3" maxlength="2000" placeholder="Digite sua mensagem..." required></textarea><div class="reply-actions"><span>Até 2000 caracteres</span><button class="button button-primary" type="submit">Enviar mensagem <span aria-hidden="true">→</span></button></div></form>
                                <?php else: ?><div class="resolved-note"><span>✓</span>Esta solicitação foi encerrada e não aceita novas mensagens.</div><?php endif; ?>
                            </div>
                            <?php if ($usuario['tipo'] === 'equipe'): ?><aside class="panel actions-panel"><div class="panel-heading"><div><h2>Ações</h2><p>Gerencie o andamento do ticket.</p></div></div>
                                <?php if ($transicoes): ?><form method="post" class="form-stack"><input type="hidden" name="csrf_token" value="<?= web_escape($csrf) ?>"><input type="hidden" name="acao" value="status_ticket"><input type="hidden" name="retorno" value="ticket"><input type="hidden" name="ticket_id" value="<?= (int) $ticket['id'] ?>"><label>Alterar status<select name="status" required><option value="">Escolha uma ação</option><?php foreach ($transicoes as $transicao): ?><option value="<?= web_escape($transicao) ?>"><?= web_escape(web_status_label($transicao)) ?></option><?php endforeach; ?></select></label><button class="button button-secondary button-wide" type="submit">Atualizar status</button></form><?php else: ?><p class="muted small-copy">Este ticket já foi resolvido.</p><?php endif; ?>
                                <?php if (in_array($ticket['tipo_suporte'], ['troca', 'reembolso'], true)): ?><div class="action-divider"></div><div class="approval-copy"><span class="eyebrow">ANÁLISE DA SOLICITAÇÃO</span><h3><?= $ticket['tipo_suporte'] === 'troca' ? 'Solicitação de troca' : 'Solicitação de reembolso' ?></h3><p><?= (int) $ticket['aprovado'] === 1 ? 'A solicitação já foi aprovada e enviada às áreas responsáveis.' : 'Ao aprovar, o estoque será notificado' . ($ticket['tipo_suporte'] === 'reembolso' ? ' e o estorno será encaminhado ao financeiro.' : '.') ?></p></div><?php if ((int) $ticket['aprovado'] === 0): ?><form method="post"><input type="hidden" name="csrf_token" value="<?= web_escape($csrf) ?>"><input type="hidden" name="acao" value="aprovar_ticket"><input type="hidden" name="retorno" value="ticket"><input type="hidden" name="ticket_id" value="<?= (int) $ticket['id'] ?>"><button class="button button-approve button-wide" type="submit">Aprovar solicitação</button></form><?php else: ?><span class="status status-resolvido">Aprovada</span><?php endif; ?><?php endif; ?>
                            </aside><?php endif; ?>
                        </section>
                    <?php endif; ?>

                <?php elseif ($pagina === 'clientes'): ?>
                    <section class="page-heading"><div><span class="eyebrow">RELACIONAMENTO</span><h1>Clientes</h1><p>Consulte os dados de cadastro por CPF ou número de cliente.</p></div></section>
                    <section class="panel search-panel"><form method="get" class="search-form"><input type="hidden" name="pagina" value="clientes"><label for="busca-cliente">Buscar cliente</label><div class="search-input-row"><input id="busca-cliente" name="q" value="<?= web_escape($buscaCliente) ?>" placeholder="Digite um CPF ou ID do cliente" autocomplete="off"><button class="button button-primary" type="submit">Buscar <span aria-hidden="true">⌕</span></button></div><p class="form-footnote">Pesquise pelo CPF completo ou pelo identificador do cadastro.</p></form></section>
                    <?php if ($buscaCliente !== ''): ?><section class="panel">
                        <div class="panel-heading"><div><h2>Resultado da busca</h2><p>Dados de contato e cadastro.</p></div></div>
                        <?php if (!$clienteEncontrado): ?><div class="empty-state"><span class="empty-icon">⌕</span><strong>Nenhum cliente encontrado</strong><p>Confira o CPF ou identificador e tente novamente.</p></div>
                        <?php else: ?><div class="client-profile"><div class="avatar avatar-large"><?= web_escape(mb_strtoupper(mb_substr($clienteEncontrado['nome'], 0, 1))) ?></div><div class="client-main"><span class="eyebrow">CLIENTE #<?= (int) $clienteEncontrado['id'] ?></span><h2><?= web_escape($clienteEncontrado['nome']) ?></h2><p><?= web_escape($clienteEncontrado['email']) ?></p></div></div><div class="client-details"><div><span>CPF</span><strong><?= web_escape($clienteEncontrado['cpf']) ?></strong></div><div><span>TELEFONE</span><strong><?= web_escape($clienteEncontrado['telefone']) ?></strong></div><div><span>CADASTRADO EM</span><strong><?= web_escape(date('d/m/Y', strtotime($clienteEncontrado['created_at']))) ?></strong></div></div><?php endif; ?>
                    </section><?php endif; ?>

                <?php elseif ($pagina === 'integracoes'): ?>
                    <section class="page-heading"><div><span class="eyebrow">OPERAÇÃO CONECTADA</span><h1>Eventos de integração</h1><p>Acompanhe notificações encaminhadas às equipes do ecossistema.</p></div></section>
                    <section class="panel search-panel"><form method="get" class="integration-filters"><input type="hidden" name="pagina" value="integracoes"><label>Equipe de destino<select name="squad"><?php foreach ($squads as $opcao): ?><option value="<?= web_escape($opcao) ?>" <?= $squad === $opcao ? 'selected' : '' ?>><?= web_escape(ucfirst($opcao)) ?></option><?php endforeach; ?></select></label><label>Mostrar eventos após o ID<input type="number" name="apos" min="0" value="<?= (int) $apos ?>"></label><button class="button button-primary" type="submit">Filtrar eventos →</button></form><p class="form-footnote">A lista mostra até 100 eventos, do mais antigo para o mais recente. Use o último ID como cursor para consultar os próximos.</p></section>
                    <section class="panel"><div class="panel-heading"><div><h2>Fila · <?= web_escape(ucfirst($squad)) ?></h2><p><?= count($eventos) ?> evento(s) encontrados após o ID <?= (int) $apos ?>.</p></div></div>
                        <?php if (!$eventos): ?><div class="empty-state"><span class="empty-icon">⇄</span><strong>Nenhum evento nesta consulta</strong><p>Não há novos eventos para este filtro.</p></div>
                        <?php else: ?><div class="table-wrap"><table><thead><tr><th>ID</th><th>Evento</th><th>Referência</th><th>Dados</th><th>Data</th></tr></thead><tbody><?php foreach ($eventos as $evento): ?><tr><td class="table-primary">#<?= (int) $evento['id'] ?></td><td><?= web_escape($evento['tipo']) ?></td><td>#<?= (int) $evento['referencia_id'] ?></td><td><details class="payload-details"><summary>Ver payload</summary><pre><?= web_escape(json_encode(json_decode($evento['payload'], true), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?></pre></details></td><td><?= web_escape(date('d/m/Y H:i', strtotime($evento['created_at']))) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
                    </section>
                <?php endif; ?>
                <footer class="page-footer"><span>Vértice CRM</span><span>Relacionamento próximo, todos os dias.</span></footer>
            </div>
        </main>
    </div>
<?php endif; ?>
</body>
</html>
