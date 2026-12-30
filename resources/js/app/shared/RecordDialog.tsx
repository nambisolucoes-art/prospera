import { useContext, type ComponentProps, type ReactNode } from 'react';
import Modal from '@/components/Modal/Modal';
import CardBox from '@/components/CardBox/CardBox';
import { RecordTabTitle } from '@/components/PageTabs/RecordTabs';
import { joinClassNames } from '@/utils/joinClassNames';
import { RecordFormContext } from '@/components/PageTabs/RecordTabsContext';

export default function RecordDialog(props: Omit<ComponentProps<typeof Modal>, 'children'> & { children: ReactNode; inline?: boolean }) {
  const record = useContext(RecordFormContext);
  if (!record && !props.inline) return <Modal {...props} />;

  return <section className={joinClassNames("record-tabs__editor", props.contentClassName)}>
    {record ? <RecordTabTitle>{props.title}</RecordTabTitle>
      : <h2 className="record-tabs__title">{props.title}</h2>}
    <CardBox>{props.children}</CardBox>
  </section>;
}
