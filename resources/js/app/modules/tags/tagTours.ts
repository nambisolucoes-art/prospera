import type {
  TourStep,
} from '@/components/GuidedTour/GuidedTour.types';
export function tagFormTourSteps(): TourStep[] {
  return [
    {
      id: 'tag-fields',
      target: '[data-tour="tag-fields"]',
      title: 'Dados da etiqueta',
      text: [
        'Informe nome, módulo e situação (Ativa ou Inativa). Etiquetas inativas mantêm os vínculos existentes e deixam de aparecer para novas seleções. A cor cadastrada será usada nos marcadores e seletores de pessoas.',
        'Digite o hexadecimal ou clique na amostra para abrir o seletor de cor.',
      ],
      group: 'Cadastro de etiqueta',
    },
    {
      id: 'tag-modal-actions',
      target: '[data-tour="tag-editor"] [data-tour="form-actions"]',
      title: 'Salvar ou cancelar',
      text: 'Salvar valida os dados e atualiza a lista. Cancelar sai do formulário sem gravar. O tutorial não salva dados.',
      group: 'Cadastro de etiqueta',
    },
  ];
}
