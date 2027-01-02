import { screenPath } from '@/utils/organizationContext';
import { tagFormTourSteps } from '@/app/modules/tags/tagTours';
import { catalogFormTourSteps } from '@/app/modules/employees/catalogs/catalogTours';
import { departmentsConfig, jobTitlesConfig } from '@/app/modules/employees/catalogs/CompanyCatalog.types';
import { pageHeaderTourSteps } from '@/components/PageHeader/PageHeaderTour';
import { businessListTourSteps } from '@/components/MainTable/MainTableTour';
import { auditDetailTourSteps } from '@/app/modules/audit/auditTours';
import type {
  TourDefinition,
  TourStep,
} from '@/components/GuidedTour/GuidedTour';
const at = (target: string, title: string, text: string): TourStep => ({
  target: '[data-tour="' + target + '"]',
  title,
  text,
});
export function tourFor(
  path: string,
  permissions: string[],
): TourDefinition | undefined {
  const routePath = screenPath(path);
  const inAccount = /^\/conta(?:\/|$)/.test(routePath);
  path = routePath.replace(/^\/conta\/ajuda/, '/ajuda');

  let title = '',
    help = '',
    steps: TourStep[] = [];
  const list = (name: string, _search: string, _table: string) =>
    businessListTourSteps({
      filters: `Encontre ${name} pela busca e pelos filtros. A lista atualiza automaticamente. A lupa à direita e Enter também executam a pesquisa.`,
    });
  const form = (targets: TourStep[]) => [
    ...targets,
    at(
      'password-visibility',
      'Conferir a senha',
      'Use o ícone de olho para mostrar a senha deste campo. Clique novamente para ocultar. O tutorial não altera a visibilidade.',
    ),
    at(
      'form-actions',
      'Salvar alterações',
      'Revise os dados e salve. Campos obrigatórios e mensagens de validação orientam o preenchimento.',
    ),
  ];
  const accountFields = at(
    'business-form',
    'Dados da conta',
    'Preencha a identificação, o endereço e os contatos do contratante.',
  );
  if (path === '/contas') {
    title = 'Selecionar conta';
    help = 'acesso-contas';
    steps = [
      ...businessListTourSteps({ filters: 'Confira as contas vinculadas à sua identidade.' }),
      at('account-selection', 'Abrir uma conta',
        'Confira a situação e os cargos. Abrir conta muda somente esta aba. Vínculos suspensos não permitem entrada.'),
    ];
  } else if (/^\/convites\/[A-Za-z0-9]{64}$/.test(path)) {
    title = 'Convite para conta';
    help = 'acesso-contas';
    steps = [at('account-invitation', 'Conferir e aceitar',
      'Confira a conta, o cargo e a validade. Salvar confirma o aceite. O tutorial não aceita o convite.')];
  } else if (/^\/conta\/itens$/.test(path)) {
    title = 'Itens';
    help = 'itens';
    steps = [
      ...list('itens', 'items-search', 'items-table'),
      at('items-actions', 'Ações do item',
        'Use o ícone de informação para consultar o item em uma janela. Use o lápis para editar ou a ação de situação para ativar ou inativar.'),
      at('items-editor', 'Cadastro do item', 'Comece pela descrição enquanto as opções da conta carregam. Depois, informe a unidade. Se tiver permissão, cadastre uma unidade pelo seletor.'),
      at('items-inactive', 'Inativo', 'Marque abaixo do custo de referência para inativar o item.'),
      at('items-revenue', 'Receita', 'Marque Item de receita para selecionar uma conta analítica ativa de Receita e configurar seu rateio. Se tiver permissão, cadastre uma conta de Receita pelo seletor.'),
      at('items-expense', 'Despesa', 'Marque Item de despesa para selecionar uma conta analítica ativa de Despesa e configurar um rateio separado.'),
      at('revenue_allocation', 'Centros de custos da receita',
        'Use Adicionar na tabela para preencher centro e percentual. Use a paginação no rodapé e a borracha para excluir as linhas selecionadas.'),
      at('expense_allocation', 'Centros de custos da despesa',
        'Use a tabela da despesa para configurar seu próprio rateio.'),
      at('form-actions', 'Concluir o cadastro', 'Salve ou volte à lista com os filtros preservados.'),
    ];
  } else if (/^\/conta\/(?:plano-de-contas|centros-de-custo)$/.test(path)) {
    title = path.endsWith('/plano-de-contas') ? 'Plano de contas' : 'Centros de custos';
    help = 'classificacoes-financeiras';
    steps = [
      at('financial-registry-search', 'Buscar por código ou nome',
        'Digite parte do código ou do nome. A árvore abre os caminhos até os resultados.'),
      at('financial-registry-expand', 'Expandir ou recolher tudo',
        'Use os botões acima da árvore para abrir ou fechar os grupos.'),
      at('financial-registry-export', 'Exportar em PDF ou CSV',
        'Abra o PDF em outra guia para imprimir ou baixar, ou baixe o CSV para usar em planilha. Com uma busca aplicada, o arquivo traz só os resultados e seus superiores.'),
      at('financial-registry-tree', 'Árvore de classificações',
        'Abra os filhos à esquerda. Use o botão + na linha de um sintético ativo para abrir o cadastro com o prefixo fixo e o número final sugerido. No desktop, clique duas vezes no texto da linha para abrir a edição.'),
      at('financial-registry-form', 'Dados do cadastro',
        'No Cadastro, o código informa o superior. No Plano de contas, os filhos herdam a natureza e a classificação do grupo quando definida.'),
    ];
  } else if (path === '/conta/financeiro/contas-a-receber' || path === '/conta/financeiro/contas-a-pagar') {
    const receiving = path.endsWith('receber');
    title = receiving ? 'Contas a receber' : 'Contas a pagar';
    help = 'contas-a-receber-e-a-pagar';
    steps = [
      ...businessListTourSteps({ filters: 'Busque por descrição, contraparte ou documento. A lista traz todas as situações: no filtro, marque só as que quer ver.', moreFilters: 'Abra a faixa para filtrar por contraparte, formas, caixa ou banco, valor, competência, item e classificação.', overview: 'Veja os totais do filtro inteiro, em todas as páginas. Clique no título para recolher ou abrir.' }),
      at('entry-title-actions', 'Ações', 'Marque as parcelas e escolha: quitar, estornar, renegociar, duplicar ou imprimir recibo e demonstrativo.'),
      at('entry-export', 'Exportar', 'O botão de PDF abre o menu com Retrato, Paisagem e Sintético. O de CSV baixa a planilha. Os dois seguem os filtros da tela.'),
      at('entry-data', 'Dados gerais', 'A descrição é o nome do título na listagem. Em branco, vale o nome do item. Clique na contraparte para abrir a lista e busque por nome, CPF ou CNPJ. A competência acompanha a emissão até você escolher outra.'),
      at('entry-items', 'Itens', 'Use + para abrir a janela e escolher o item. Valor, plano de contas e centros de custos vêm do cadastro dele, e podem mudar só aqui.'),
      at('entry-installments', 'Parcelas', 'Use + para adicionar uma parcela ou o raio para gerar várias com simulação. O lápis edita a parcela, inclusive o vencimento.'),
      at('entry-settle', receiving ? 'Recebimento' : 'Pagamento', 'Marque para dar baixa junto com o cadastro, no todo ou em parte. Cada forma tem a própria data.'),
      at('entry-history', 'Baixas registradas', 'Abra uma linha para ver a composição. Corrigir e Estornar mantêm o histórico.'),
      at('entry-attachments', 'Anexos', 'Guarde nota, boleto ou comprovante. O envio vale na hora, sem precisar salvar a ficha.'),
    ];
  } else if (path === '/conta/financeiro/cartoes-a-receber') {
    title = 'Cartões a receber';
    help = 'cartoes-a-receber';
    steps = businessListTourSteps({ filters: 'Busque por cliente, recibo ou documento e filtre por situação. Marque os recebíveis e use Compensar, à direita. Se o banco mostra outro valor, use Conciliar depósito em Ações.', moreFilters: 'Abra a faixa para filtrar por prazo, maquineta, conta e período e mudar a ordem.', overview: 'Veja os totais do filtro inteiro, em todas as páginas. Clique no título para recolher ou abrir.' });
  } else if (path === '/conta/financeiro/cartoes-a-pagar') {
    title = 'Cartões a pagar';
    help = 'cartoes-a-pagar';
    steps = [
      ...businessListTourSteps({ filters: 'Escolha o cartão para ver as compras dele. Marque as que vieram na fatura e use Faturar, à direita, para abrir o título em Contas a pagar.', moreFilters: 'Abra a faixa para filtrar por prazo, mês da fatura e período.' }),
      at('card-bills-months', 'Faturas', 'Veja cada mês, com o que falta faturar e o que já foi faturado. Clique em uma fatura para mostrar só as compras dela.'),
    ];
  } else if (path === '/conta/financeiro/cheques') {
    title = 'Controle de cheques';
    help = 'controle-de-cheques';
    steps = [
      ...businessListTourSteps({ filters: 'Busque por número, titular, cliente ou fornecedor e filtre por situação. Marque os cheques e escolha a operação em Ações.', moreFilters: 'Abra a faixa para filtrar por tipo, banco, conta atual e período e mudar a ordem.', overview: 'Veja os totais do filtro inteiro, em todas as páginas. Cada cheque entra só na situação em que está.' }),
      at('checks-export', 'Exportar', 'O PDF abre em outra guia e o CSV baixa a planilha. Os dois seguem os filtros da tela.'),
      at('check-form', 'Dados do cheque', 'Escolha o tipo primeiro. No cheque próprio, banco e agência vêm da conta bancária. No de terceiro, informe os dados impressos nele.'),
    ];
  } else if (path === '/conta/financeiro/contas') {
    title = 'Contas financeiras';
    help = 'contas-financeiras';
    steps = [
      at('financial-accounts-totals', 'Totais separados', 'Cada total responde a uma pergunta diferente, por isso eles não são somados. Só o disponível pode ser usado hoje.'),
      at('financial-accounts', 'Contas', 'Cada cartão mostra o saldo e o movimento do período. Passe o mouse para ver os botões de extrato, transferência e edição.'),
      at('financial-accounts-export', 'Exportar', 'O PDF abre em outra guia e o CSV baixa a planilha. Os dois seguem o período, o tipo e as inativas da tela.'),
      at('financial-account-form', 'Cadastro da conta', 'Informe o nome e o tipo. Banco, agência e número aparecem quando o tipo pede. O plano de contas segue a exigência de Configurações, Contábil.'),
    ];
  } else if (path === '/conta/financeiro/movimentacoes') {
    title = 'Movimentações entre contas';
    help = 'contas-financeiras';
    steps = [
      ...businessListTourSteps({ filters: 'Busque por número, documento ou descrição e filtre por contas, tipo e período. Desmarque contas inativas ou estornos para escondê-los.' }),
      at('movement-form', 'Cadastro da movimentação', 'Escolha o tipo de lançamento. Transferência muda duas contas. Lançamento para saldo credita ou debita uma só.'),
      at('movements-export', 'Exportar', 'O botão de PDF abre o menu com Padrão, Analítico e Sintético. O de CSV baixa a planilha. Os dois seguem os filtros da tela.'),
    ];
  } else if (path === '/conta/financeiro/extrato') {
    title = 'Extrato';
    help = 'extrato-financeiro';
    steps = [
      at('business-filters', 'Conta e período', 'Escolha a conta e as datas. Os arquivos exportados seguem os mesmos filtros.'),
      at('business-overview', 'Visão geral', 'Saldo anterior, créditos, débitos e saldo final são sempre os reais da conta, mesmo com linhas ocultas.'),
      at('statement-expand', 'Expandir ou recolher tudo', 'Abra todos os dias de uma vez ou recolha para comparar só os saldos.'),
      at('statement-tree', 'Movimentações por dia', 'Cada dia mostra as movimentações dentro e termina com o saldo do dia. C é crédito e D é débito.'),
      at('statement-export', 'Exportar', 'O botão de PDF abre o menu com Retrato e Paisagem. O de CSV baixa a planilha. Todos seguem os filtros da tela.'),
    ];
  } else if (path === '/conta/financeiro/formas-de-pagamento') {
    title = 'Formas de pagamento e recebimento';
    help = 'cadastros-financeiros';
    steps = businessListTourSteps({ filters: 'Busque pelo nome. Comece pelas sugestões quando a lista estiver vazia.' });
  } else if (path === '/conta/financeiro/maquinetas') {
    title = 'Maquinetas';
    help = 'cadastros-financeiros';
    steps = businessListTourSteps({ filters: 'Busque pelo nome, pelo código ou pela operadora.' });
  } else if (path === '/conta/financeiro/cartoes-de-credito') {
    title = 'Cartões de crédito';
    help = 'cadastros-financeiros';
    steps = businessListTourSteps({ filters: 'Busque pela descrição, pelo final, pela bandeira ou pelo fornecedor.' });
  } else if (path === '/conta/financeiro/bandeiras') {
    title = 'Bandeiras de cartão';
    help = 'cadastros-financeiros';
    steps = businessListTourSteps({ filters: 'Busque pelo nome. Comece pelas sugestões quando a lista estiver vazia.' });
  } else if (path === '/conta/financeiro/bancos') {
    title = 'Bancos';
    help = 'cadastros-financeiros';
    steps = businessListTourSteps({ filters: 'Busque pelo código ou pelo nome da instituição.' });
  } else if (path === '/conta/financeiro/tipos-de-conta') {
    title = 'Tipos de conta';
    help = 'cadastros-financeiros';
    steps = businessListTourSteps({ filters: 'Confira os tipos usados no cadastro das contas financeiras.' });
  } else if (path === '/conta/configuracoes/financeiro') {
    title = 'Configurações do financeiro';
    help = 'configuracao-financeira';
    steps = [
      at('financial-settings', 'Parâmetros', 'Escolha o plano de contas de cada valor que não vem dos itens. Salve tudo de uma vez.'),
      at('financial-period-lock', 'Bloqueio por data', 'Impeça mudanças em períodos já conferidos. A mudança pede motivo.'),
    ];
  } else if (path === '/conta/configuracoes/documentos') {
    title = 'Recibos e documentos';
    help = 'recibos-e-documentos';
    steps = [
      at('document-header', 'Cabeçalho dos PDFs', 'O logo e as linhas que abrem todos os PDFs da conta. Sem personalizar, valem os dados da empresa principal.'),
      at('document-receipt', 'Texto do recibo', 'Os campos entre chaves são trocados pelos dados do recebimento. Confira o exemplo antes de salvar.'),
    ];
  } else if (path === '/conta/sistema/consumo') {
    title = 'Consumo';
    help = 'consumo';
    steps = [
      at('storage-usage', 'Espaço usado pela conta', 'Cada cor é uma natureza de arquivo, com o espaço que ela ocupa.'),
      ...businessListTourSteps({ filters: 'Busque pelo nome ou escolha a natureza do arquivo.' }),
    ];
  } else if (path === '/conta/unidades-de-medida') {
    title = 'Unidades de medida';
    help = 'unidades-de-medida';
    steps = businessListTourSteps({ filters: 'Confira as unidades de medida da conta.' });
  } else if (path === '/user/confirm-password') {
    title = 'Confirmar acesso';
    help = 'seguranca';
    steps = [
      at(
        'security-confirm',
        'Confirmar sua identidade',
        'Informe sua senha atual para abrir as configurações de segurança. Use o ícone de olho para mostrar ou ocultar a senha.',
      ),
    ];
  } else if (path === '/dashboard' || path === '/saas/contas') {
    title = 'Contas';
    help = 'contas';
    steps = [
      ...list('contas', 'business-filters', 'business-list'),
      ...form([
        accountFields,
        at(
          'account-first-company',
          'Primeira empresa',
          'Use Sim para criar a empresa do contratante e seu estabelecimento principal. Com CNPJ, informe se ele é da sede ou de uma filial. Use Não para editar os dados sugeridos antes de salvar.',
        ),
      ]),
    ];
  } else if (/^\/saas\/contas\/\d+\/editar$/.test(path)) {
    title = 'Editar conta';
    help = 'contas';
    steps = form([accountFields]);
  } else if (path === '/conta') {
    title = 'Início';
    help = 'dados-da-conta';
    steps = [
      at(
        'home-pending',
        'Pendências da organização',
        'Empresas sem CNPJ ou CPF aparecem aqui. Abra a empresa para completar a identificação fiscal.',
      ),
      at(
        'home-organization',
        'Conta e organização',
        'Os cartões levam à Organização. Abra a conta, as empresas ou seus estabelecimentos conforme suas permissões.',
      ),
      at(
        'organization-switcher',
        'Configurar a área de trabalho',
        'Marque uma ou várias unidades. A caixa no fim da linha marca toda a empresa. Clique fora da lista para aplicar a seleção nesta aba e salvá-la como padrão. Abrir área de trabalho, no fim da lista, leva às unidades marcadas.',
      ),
    ];
  } else if (/^\/conta\/estabelecimento\/[a-z0-9][a-z0-9-]{1,39}$/.test(path)) {
    title = path.endsWith('/todos') ? 'Área de trabalho' : 'Início do estabelecimento';
    help = 'estabelecimento-atual';
    steps = [
      at(
        'organization-switcher',
        'Configurar a área de trabalho',
        'Marque uma ou várias unidades. A caixa no fim da linha marca toda a empresa. Clique fora da lista para aplicar a seleção nesta aba e salvá-la como padrão.',
      ),
      at(
        'establishment-home-summary',
        'Estabelecimentos da área de trabalho',
        'Confira as unidades desta aba. Quando a tela pedida funciona com uma unidade por vez, escolha aqui o estabelecimento. Ao abrir uma unidade, Ver cadastro e Editar aparecem conforme as permissões do seu cargo.',
      ),
      at(
        'establishment-home-tabs',
        'Contexto desta aba',
        'O endereço mantém a seleção ao atualizar a página. Para salvar um registro operacional, abra o estabelecimento de destino.',
      ),
    ];
  } else if (/^\/conta\/estabelecimento\/[a-z0-9][a-z0-9-]{1,39}\/(clientes|fornecedores)\/(cadastrar|[a-z0-9][a-z0-9-]{1,39}\/\d+\/editar)$/.test(path)) {
    const customers = path.includes('/clientes/');
    const editing = path.endsWith('/editar');
    title = `${editing ? 'Editar' : 'Cadastrar'} ${customers ? 'cliente' : 'fornecedor'}`;
    help = customers ? 'clientes' : 'fornecedores';
    steps = form([
      at('commercial-registration-company', 'Empresa responsável', editing
        ? 'Confira a empresa desta ficha. Marque empresas para criar ou reativar vínculos e desmarque para inativá-los, conforme suas permissões.'
        : 'Marque uma ou mais empresas para cadastrar os vínculos em um único salvamento.'),
      at('person-identity', 'Identificação', editing
        ? 'Confira a ficha e altere os campos autorizados. Corrigir o tipo de pessoa ou o CPF ou CNPJ vale para todos os vínculos.'
        : 'Selecione Pessoa física para buscar por CPF ou Pessoa jurídica para buscar por CNPJ. Ao preencher o documento completo, aguarde a busca automática ou use a lupa para buscar na hora.'),
      at('person-address', 'Endereço', 'Complete o endereço do cadastro compartilhado conforme suas permissões.'),
      at('person-contact', 'Contato', 'Use o botão de adição da tabela para incluir telefones, WhatsApp e e-mails, cada um com tipo, nome e descrição. O lápis edita a linha e a borracha exclui os contatos selecionados.'),
      at('person-tags', 'Etiquetas', 'A etiqueta do papel vem marcada. Selecione as etiquetas adicionais do módulo.'),
    ]);
  } else if (/^\/conta\/estabelecimento\/[a-z0-9][a-z0-9-]{1,39}\/(clientes|fornecedores)$/.test(path)) {
    const customers = path.endsWith('/clientes');
    title = customers ? 'Clientes' : 'Fornecedores';
    help = customers ? 'clientes' : 'fornecedores';
    steps = [
      at(
        'organization-switcher',
        'Empresas da área de trabalho',
        'A lista considera as empresas das unidades marcadas. Duas unidades da mesma empresa mostram a mesma relação uma única vez.',
      ),
      ...businessListTourSteps({
        filters: 'Busque por nome, e-mail, CPF ou CNPJ e filtre pela situação e, com várias empresas, pela empresa.',
        table: 'Cada linha é a relação de uma pessoa com uma empresa. Use Visualizar cadastro para abrir a ficha, Editar para alterar os dados e Ativar ou Inativar para mudar a situação da relação, conforme seu cargo.',
      }),
    ];
  } else if (path === '/conta/institucional') {
    title = 'Perfil institucional';
    help = 'perfil-institucional';
    steps = [
      at(
        'institutional-owners',
        'Empresas e estabelecimentos',
        'A lista traz as empresas e os estabelecimentos que o seu acesso alcança. Abra o perfil da empresa para definir o padrão institucional e o de cada unidade para herdar, personalizar ou desativar seções.',
      ),
    ];
  } else if (/^\/conta\/(empresa|estabelecimento)\/[a-z0-9][a-z0-9-]{1,39}\/institucional$/.test(path)) {
    const unit = path.startsWith('/conta/estabelecimento/');
    title = 'Perfil institucional';
    help = 'perfil-institucional';
    steps = [
      at('profile-tabs', 'Abas do perfil', 'Use Perfil institucional para editar a apresentação e os contatos. Na aba Fotos do cadastro, escolha a marca. Em Site, ajuste cores e fontes e confira a prévia. Em Horários, revise a semana e as exceções.'),
      at(
        'institutional-sections',
        'Perfil institucional, site e horários',
        unit
          ? 'Cada seção mostra o valor efetivo desta unidade. A empresa define o padrão e a unidade pode herdar, personalizar ou, quando permitido, desativar a seção.'
          : 'Cada seção mostra o valor definido pela empresa. Os estabelecimentos herdam esse padrão, a menos que personalizem ou desativem a seção.',
      ),
      at(
        'institutional-origin',
        'Origem do conteúdo',
        'Informa de onde vem o valor: própria, herdada da empresa ou padrão da plataforma. Seções editoriais ficam como rascunho até a publicação, e as operacionais (contatos, redes sociais e horário de funcionamento) valem ao salvar.',
      ),
      at(
        'institutional-publish',
        'Publicar alterações',
        'Publica as seções editoriais com rascunho alterado. Antes de confirmar, o resumo mostra quantas unidades herdam e serão atingidas e quantas têm conteúdo próprio e não serão afetadas.',
      ),
      at(
        'hours-panel',
        'Situação e exceções de horário',
        unit
          ? 'Mostra como a unidade está agora, no fuso dela, e as exceções por data. A alteração vale ao salvar e aparece nos sites publicados.'
          : 'Mostra a situação de cada unidade agora e as exceções da empresa. A alteração vale ao salvar e aparece nos sites publicados.',
      ),
      at(
        'hours-now',
        'Aberto agora',
        'A condição é calculada na hora, com a data e a hora locais da unidade, os turnos do dia e as exceções. Ela nunca é gravada: muda sozinha com o relógio.',
      ),
      at(
        'hours-timezone',
        'Fuso horário',
        'O fuso IANA da unidade define a hora local dos horários, inclusive no horário de verão, e a data usada na vigência das lotações. Trocar o fuso não altera nenhuma data gravada.',
      ),
      at(
        'hours-exceptions',
        'Exceções de horário',
        unit
          ? 'Feriado, fechamento temporário e horário especial por data. As exceções desta unidade valem só para ela; as da empresa que a alcançam aparecem como herdadas.'
          : 'Feriado, fechamento temporário e horário especial por data. Alcançam as unidades que herdam o horário e, só se você marcar, as que têm horário próprio.',
      ),
      at(
        'hours-add-exception',
        'Cadastrar exceção',
        unit
          ? 'Informe o tipo, as datas (o último dia vale inteiro) e, no horário especial, os turnos. Períodos do mesmo dono não podem se sobrepor.'
          : 'Informe o tipo e as datas. O resumo mostra quais unidades serão alcançadas. Para atingir também as que têm horário próprio, marque a opção e confirme o resumo: a exceção continua alcançando essas unidades durante todo o período, mesmo as que adotarem horário próprio depois.',
      ),
      ...(unit
        ? [at('institutional-address', 'Exibir endereço', 'O endereço é o do cadastro do estabelecimento e nunca é copiado. Por padrão não é público. Ligue a opção só se quiser exibi-lo.')]
        : [at('hours-units', 'Unidades agora', 'Cada unidade mostra se está aberta, fechada ou com horário não informado agora, e se herda o horário da empresa ou tem o próprio.')]),
    ];
  } else if (path === '/conta/midia') {
    title = 'Mídia';
    help = 'midia';
    steps = [
      at(
        'media-owners',
        'Empresas e estabelecimentos',
        'A lista traz as empresas e os estabelecimentos cuja biblioteca de imagens o seu acesso alcança. Abra a biblioteca da empresa (corporativa e locais) ou a de uma unidade.',
      ),
    ];
  } else if (/^\/conta\/(empresa|estabelecimento)\/[a-z0-9][a-z0-9-]{1,39}\/midia$/.test(path)) {
    const unit = path.startsWith('/conta/estabelecimento/');
    title = 'Mídia';
    help = 'midia';
    steps = [
      at(
        'media-upload',
        'Enviar imagem',
        'Envie JPEG, PNG ou WebP de até 5 MB. O tipo é conferido pelo conteúdo e a imagem é otimizada durante o envio, sem metadados. Enviar não publica nada: a imagem só fica na biblioteca.',
      ),
      at(
        'media-filters',
        'Filtros',
        'Filtre por uso (logotipo, banner, galeria, foto profissional e imagem de compartilhamento), por biblioteca (corporativa ou local) e busque no texto alternativo.',
      ),
      at(
        'media-grid',
        'Imagens da biblioteca',
        unit
          ? 'Cada cartão abre os detalhes: texto alternativo, licença, variantes e exclusão. A biblioteca corporativa da empresa aparece só para consulta; a biblioteca local é da unidade. Imagens sem texto alternativo trazem um aviso.'
          : 'Cada cartão abre os detalhes: texto alternativo, licença, variantes, download do original e exclusão. A empresa gerencia a biblioteca corporativa e as bibliotecas locais. Imagem em uso não é apagada: a exclusão fica solicitada.',
      ),
      at(
        'media-empty',
        'Biblioteca vazia',
        'Sem imagens, use Enviar imagem para incluir a primeira. Nada é publicado automaticamente.',
      ),
    ];
  } else if (path === '/conta/colaboradores') {
    title = 'Colaboradores';
    help = 'colaboradores';
    steps = [
      ...businessListTourSteps({
        filters: 'Busque por nome, e-mail, CPF ou CNPJ e filtre pela situação do vínculo, pela empresa (quando você alcança mais de uma), por estabelecimento, departamento, função e situação da lotação. Os filtros de lotação valem para a mesma lotação: unidade e função combinadas só encontram quem tem as duas na mesma lotação. Quem lista usuários também filtra pelo acesso à conta.',
        table: 'Cada linha é uma pessoa, com as empresas em que ela é colaboradora e as unidades das lotações vigentes ou futuras (principal indicada), dentro do que o seu acesso alcança. Colaborador não é usuário: ser colaborador não concede acesso nem permissões. Use Visualizar cadastro para consultar e Editar para abrir a ficha e administrar cada vínculo.',
      }),
    ];
  } else if (/^\/conta\/colaboradores\/(cadastrar|\d+\/editar)$/.test(path)) {
    const editing = path.endsWith('/editar');
    title = editing ? 'Ficha do colaborador' : 'Cadastro de colaborador';
    help = 'colaboradores';
    steps = form(editing
      ? [
        at('person-identity', 'Dados centrais da pessoa', 'Identidade, documento e contatos valem para todas as empresas e para os demais papéis da pessoa, como cliente e fornecedor. Os campos aparecem conforme suas permissões.'),
        at('employee-tags', 'Etiquetas', 'As etiquetas são derivadas dos vínculos e dos outros papéis da pessoa. Não podem ser atribuídas nem removidas aqui.'),
        at('employee-links', 'Vínculos empresariais', 'Tabela com uma linha por empresa: situação, etiquetas, contatos profissionais e resumo das lotações. O lápis abre a edição do vínculo numa janela. Salvar um vínculo não altera os outros.'),
        at('employee-assignments', 'Lotações', 'O botão de lotações de cada empresa abre a janela com os períodos, o histórico e as ações: adicionar, corrigir, alterar função ou departamento, encerrar e tornar principal. Lotação é o período em que o colaborador atua em um estabelecimento, com a função e o departamento daquele período. Estabelecimento é a unidade, departamento é a área da empresa e função é a atividade profissional. A principal é a lotação de referência: só pode haver uma por período. Vigência vai do primeiro ao último dia, inclusive, na data local do fuso do estabelecimento da lotação, e sem data final significa sem data definida. Cada lotação mostra de onde vêm os contatos profissionais: herdados do vínculo, personalizados na unidade ou sem contato local, de forma intencional.'),
        at('employee-add-link', 'Vincular a outra empresa', 'Marque as empresas em que você pode cadastrar e que ainda não têm vínculo da pessoa.'),
      ]
      : [
        at('employee-companies', 'Empresas', 'Marque uma ou mais empresas. Cada uma recebe um vínculo de colaborador independente, gravado numa única operação. Com uma só empresa autorizada, este passo não aparece.'),
        at('person-identity', 'Pessoa', 'Informe o CPF ou CNPJ completo e aguarde a busca (ou use a lupa). Se a pessoa já existe na conta, ela é reaproveitada sem duplicar o documento.'),
        at('employee-tags', 'Etiquetas', 'A etiqueta Colaborador vem fixa e é derivada do vínculo. Escolha também as etiquetas do módulo Colaboradores, que valem para todos os vínculos criados.'),
        at('employee-work-contacts', 'Contatos profissionais', 'Opcionais e próprios de cada empresa. Não alteram os contatos centrais da pessoa.'),
      ]);
  } else if (/^\/conta\/(departamentos|funcoes)$/.test(path)) {
    const departments = path.endsWith('/departamentos');
    const config = departments ? departmentsConfig : jobTitlesConfig;
    title = config.title;
    help = 'departamentos-funcoes';
    steps = [
      ...businessListTourSteps({
        filters: departments
          ? 'Busque pelo nome do departamento, sem se preocupar com acentos ou maiúsculas, e filtre pela empresa (quando você alcança mais de uma) e pela situação. A lista se atualiza automaticamente.'
          : 'Busque pelo nome da função, sem se preocupar com acentos ou maiúsculas, e filtre pela empresa (quando você alcança mais de uma) e pela situação. A lista se atualiza automaticamente.',
        table: departments
          ? 'Cada linha é um departamento de uma empresa, mostrada na coluna Empresa. A lista traz as empresas que o seu acesso alcança. Use Visualizar cadastro para consultar e Editar para alterar o nome ou a situação, conforme o seu cargo. Departamentos não são excluídos: inative os que não usa mais.'
          : 'Cada linha é uma função de uma empresa, mostrada na coluna Empresa. A lista traz as empresas que o seu acesso alcança. Função é a atividade profissional, diferente do Cargo, que é o papel de acesso. Use Visualizar cadastro para consultar e Editar para alterar o nome ou a situação. Funções não são excluídas: inative as que não usa mais.',
      }),
      ...catalogFormTourSteps(config),
    ];
  } else if (path === '/conta/configuracoes/contabil') {
    title = 'Contábil';
    help = 'configuracao-contabil';
    steps = [
      at('accounting-requirements', 'Obrigatoriedade por módulo',
        'Marque Sim para exigir plano de contas, centro de custos ou ambos no módulo indicado.'),
      at('form-actions', 'Salvar a configuração',
        'Salve para aplicar a regra aos próximos cadastros e edições deste módulo na conta.'),
    ];
  } else if (path === '/conta/configuracoes/organizacao') {
    title = 'Organização';
    help = 'organizacao';
    steps = [
      ...businessListTourSteps({
        filters: 'Busque por nome, código ou documento e filtre pela situação.',
        table: 'Consulte a conta contratante e os registros disponíveis conforme seu acesso.',
      }),
      at(
        'organization-account',
        'Conta contratante',
        'O lápis da conta contratante abre seus dados na aba Cadastro. Use Cadastrar acima da tabela para incluir uma empresa.',
      ),
      at(
        'organization-companies',
        'Empresas',
        'Use o ícone circular à esquerda do nome para expandir ou recolher os estabelecimentos dentro da tabela. O botão de adição nas ações cadastra um estabelecimento na empresa.',
      ),
      at(
        'organization-expand-all',
        'Expandir ou recolher tudo',
        'Alterne a exibição dos estabelecimentos das empresas desta página.',
      ),
      at(
        'organization-establishments',
        'Estabelecimentos',
        'Nas linhas expandidas, confira situação, classificação fiscal e unidade principal. O lápis abre a edição na aba Cadastro.',
      ),
    ];
  } else if (path === '/conta/editar') {
    title = 'Dados da conta';
    help = 'dados-da-conta';
    steps = form([
      at(
        'business-form',
        'Dados do contratante',
        'Atualize nome, contatos e endereço do contratante. O documento e o plano são mantidos pela plataforma. Os dados fiscais das empresas ficam em Empresas.',
      ),
    ]);
  } else if (path === '/conta/empresas') {
    title = 'Empresas';
    help = 'empresas';
    steps = businessListTourSteps({
      filters: 'Busque por razão social, nome fantasia, código, CNPJ ou CPF e filtre pela situação. A lista se atualiza automaticamente.',
      table: 'Cada linha é uma empresa da conta, com a quantidade de estabelecimentos. Visualizar mostra os dados da empresa. Para abrir as unidades, expanda a empresa em Organização.',
    });
  } else if (/^\/conta\/empresas\/(cadastrar|\d+\/editar)$/.test(path)) {
    title = 'Cadastro de empresa';
    help = 'empresas';
    steps = form([
      at(
        'company-identity',
        'Identificação da empresa',
        'Escolha Pessoa jurídica ou Pessoa física. Em CNPJ, a lupa consulta os nomes oficiais. Confira o resultado e escolha se quer preencher os campos em branco. O cadastro também aceita raiz e CNPJ alfanumérico com preenchimento manual.',
      ),
      at('company-fiscal', 'Dados fiscais', 'Regime tributário e CNAE principal valem para a empresa inteira. A situação aparece na edição conforme suas permissões.'),
      at(
        'company-primary',
        'Identificação do estabelecimento',
        'Nome, endereço e contatos ficam no mesmo grupo. A empresa nasce com o estabelecimento principal, criado junto no mesmo salvamento. Com o CNPJ completo, responda: A unidade deste CNPJ é a sede ou uma filial? Escolha Matriz para a sede ou Filial. Ao informar somente a raiz, a unidade é cadastrada sem CNPJ próprio.',
      ),
    ]);
  } else if (path === '/conta/estabelecimentos') {
    title = 'Estabelecimentos';
    help = 'estabelecimentos';
    steps = businessListTourSteps({
      filters: 'Busque por nome, código ou CNPJ e filtre por situação. O filtro de empresa aparece quando a conta tem mais de uma empresa.',
      table: 'O selo Principal indica a unidade padrão da empresa. Matriz, Filial ou Sem CNPJ próprio é a classificação jurídica informada. A bandeira torna uma unidade a principal.',
    });
  } else if (/^\/conta\/estabelecimentos\/(cadastrar|\d+\/editar)$/.test(path)) {
    title = 'Cadastro de estabelecimento';
    help = 'estabelecimentos';
    steps = form([
      at(
        'establishment-identity',
        'Identificação da unidade',
        'Escolha a empresa no cadastro. Na edição a empresa fica fixa, para que registros não mudem de pessoa jurídica. Tornar principal fica no topo da tela.',
      ),
      at(
        'establishment-fiscal',
        'Identificação fiscal',
        'Matriz e Filial são a classificação fiscal que você informa, sem dedução pela ordem do CNPJ. Filiais podem ser cadastradas sem a matriz; quando ela existe e você pode visualizá-la, aparece como referência. Informe o CNPJ completo, com a mesma raiz da empresa. Para um CNPJ numérico, a lupa pode preencher os nomes vazios.',
      ),
      at('establishment-address', 'Endereço', 'Endereço da unidade, com consulta opcional de CEP.'),
      at('establishment-contact', 'Contatos', 'Use o botão de adição da tabela para incluir telefones, WhatsApp e e-mails da unidade, cada um com tipo, nome e descrição.'),
    ]);
  } else if (
    /^\/conta\/etiquetas(?:\/(?:cadastrar|\d+\/editar))?$/.test(path)
  ) {
    title = 'Etiquetas';
    help = 'etiquetas';
    steps = [
      ...businessListTourSteps({
        filters: 'Busque pelo nome e filtre por módulo e situação (Ativas ou Inativas). A lista se atualiza automaticamente e preserva os demais filtros.',
        table:
          'Os marcadores usam a cor da etiqueta. Uma estrela identifica as etiquetas especiais.',
      }),
      ...tagFormTourSteps(),
    ];
  } else if (path === '/conta/cargos') {
    title = 'Cargos';
    help = 'cargos-permissoes';
    steps = businessListTourSteps({
      filters:
        'Busque pelo nome do cargo e filtre pela origem: Cargo inicial ou Personalizado. A lista se atualiza automaticamente.',
      table:
        'Consulte os cargos e suas permissões. Use as ações de visualizar e editar conforme seu acesso.',
    });
  } else if (/^\/conta\/cargos\/(cadastrar|\d+\/editar)$/.test(path)) {
    title = 'Cadastro de cargo';
    help = 'cargos-permissoes';
    steps = form([
      at(
        'role-fields',
        'Nome do cargo',
        'Defina o nome que aparecerá no acesso de usuário.',
      ),
      at(
        'role-availability',
        'Abrangência do cargo',
        'Escolha onde o cargo pode ser atribuído. Ao restringir um cargo existente, verifique e confirme as atribuições que serão removidas.',
      ),
      at(
        'role-permissions',
        'Permissões por ação',
        'Selecione cada ação permitida. O catálogo é sincronizado pelo sistema, sem cadastro manual de permissões.',
      ),
    ]);
  } else if (path === '/conta/usuarios') {
    title = 'Usuários da conta';
    help = 'usuarios';
    steps = [
      ...businessListTourSteps({ filters: 'Busque pelo nome da pessoa ou pelo e-mail de acesso.' }),
      at(
        'user-access-actions',
        'Consultar acesso e editar atribuições',
        'Use o ícone de informação para consultar os dados de acesso e os cargos. Use o ícone de atribuições para ajustar os cargos quando tiver permissão. O detalhe também oferece suspensão ou reativação do acesso autorizado.',
      ),
    ];
  } else if (path === '/conta/usuarios/cadastrar') {
    title = 'Cadastrar usuário da conta';
    help = 'usuarios';
    steps = form([
      at('user-registration', 'Tipo de cadastro', 'Escolha Pessoa já cadastrada para buscar e reaproveitar o cadastro. Confira o e-mail de acesso e escolha a forma de acesso.'),
      at('user-assignment', 'Primeira atribuição', 'Escolha Onde e Cargo para conceder acesso no local selecionado.'),
      at('user-tags', 'Etiqueta automática', 'A etiqueta Usuário é aplicada ao cadastrar o acesso na conta.'),
    ]);
  } else if (path === '/saas/bancos') {
    title = 'Bancos';
    help = 'bancos-da-plataforma';
    steps = businessListTourSteps({ filters: 'Busque pelo nome, pelo código ou pelo ISPB.' });
  } else if (path === '/saas/usuarios') {
    title = 'Usuários da plataforma';
    help = 'usuarios';
    steps = [
      ...list('usuários', 'business-filters', 'business-list'),
      ...form([
        at(
          'business-form',
          'Acesso à plataforma',
          'Preencha a identificação e a forma de acesso do usuário SaaS.',
        ),
      ]),
    ];
  } else if (path === '/settings/profile') {
    title = 'Perfil';
    help = 'perfil';
    steps = form([
      at(
        'profile-details',
        'Seu perfil',
        'Atualize sua identificação e foto de perfil.',
      ),
      at(
        'profile-access-email',
        'E-mail de acesso',
        'Informe o novo endereço e sua senha atual. A troca ocorre depois que você abre o link no novo e-mail.',
      ),
    ]);
  } else if (path === '/settings/security') {
    title = 'Segurança';
    help = 'seguranca';
    steps = [
      at('security-password', 'Senha', 'Defina uma senha segura. Use o ícone de olho de cada campo para mostrar ou ocultar a senha.'),
      at(
        'security-passkeys',
        'Chaves de acesso',
        'Cadastre uma chave para entrar com o seu dispositivo.',
      ),
      at(
        'security-two-factor',
        'Segundo fator',
        'Adicione uma confirmação extra ao acesso e guarde os códigos de recuperação.',
      ),
    ];
  } else if (path === '/settings/appearance') {
    title = 'Aparência';
    help = 'aparencia';
    steps = [
      at(
        'settings-tabs',
        'Preferências',
        'Escolha a aparência disponível nas configurações.',
      ),
    ];
  } else if (path.endsWith('/auditoria')) {
    title = 'Auditoria';
    help = 'auditoria';
    steps = [
      ...businessListTourSteps({
        filters:
          'Filtre por tipo, ação, autor, origem e período. Empresa, Estabelecimento e Nível aparecem quando há mais de uma opção no seu acesso e só restringem o que você já pode ver. Na plataforma, filtre por conta.',
        table:
          'Cada linha é uma operação. Onde mostra a conta, a empresa ou o estabelecimento afetado; Quem fez destaca as inspeções e o usuário representado. O histórico é somente leitura.',
      }),
      ...auditDetailTourSteps(
        permissions.includes(
          (path.startsWith('/saas') ? 'platform' : 'account') +
            '.audit.technical',
        ),
      ),
    ];
  } else if (path === '/ajuda') {
    title = 'Central de Ajuda';
    steps = [
      at(
        'help-search',
        'Buscar ajuda',
        'Digite uma tarefa, assunto ou palavra usada no sistema e use Buscar ou Enter. A busca consulta somente os artigos permitidos para o seu acesso.',
      ),
      at('help-categories', 'Filtrar por categoria', 'Use Todos para consultar todos os resultados ou selecione uma categoria. Os contadores mostram quantos artigos foram encontrados em cada grupo.'),
      at(
        'help-results',
        'Artigos disponíveis',
        'Os resultados mostram título, caminho e resumo. Abra um título para consultar as instruções, inclusive a seção encontrada pela busca.',
      ),
    ];
  } else if (path.startsWith('/ajuda/')) {
    title = 'Artigo de ajuda';
    steps = [
      at(
        'help-article',
        'Como executar a tarefa',
        'Leia as instruções e use os links para navegar entre os assuntos disponíveis.',
      ),
    ];
  }
  if (!title) return;
  return {
    id: path,
    title,
    steps: [
      at(
        'account-inspection-banner',
        'Acessando como outro usuário',
        'Acima da barra superior, confira o usuário e o modo da inspeção. Use Voltar ao SaaS para encerrar e retornar à plataforma.',
      ),
      ...pageHeaderTourSteps(title),
      ...steps,
    ],
    help:
      help && permissions.includes('self.help.view')
        ? (inAccount ? '@/ajuda/' : '/ajuda/') + help
        : undefined,
  };
}
