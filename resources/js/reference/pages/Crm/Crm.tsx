import PageHeader from "@/components/PageHeader/PageHeader";
import CrmDashboard from "@/reference/pages/CrmDashboard/CrmDashboard";
import CrmContacts from "@/reference/pages/CrmContacts/CrmContacts";
import CrmOpportunities from "@/reference/pages/CrmOpportunities/CrmOpportunities";
import CrmLeads from "@/reference/pages/CrmLeads/CrmLeads";
import type { CrmPageDefinition } from "./Crm.types";
import "./Crm.css";
export default function Crm({
  page,
}: {
  page: CrmPageDefinition;
}): JSX.Element {
  return (
    <section className="crmPage" aria-label={`CRM: ${page.title}`}>
      <PageHeader
        title={page.title}
        subtitle={
          page.kind === "dashboard"
            ? "Bem-vindo ao painel administrativo Prospera!"
            : undefined
        }
        breadcrumbItems={
          page.breadcrumb
            ? [
                { label: "Prospera", href: "#" },
                { label: page.breadcrumb, href: "#" },
                { label: page.title },
              ]
            : undefined
        }
      />
      {page.kind === "dashboard" ? (
        <CrmDashboard />
      ) : page.kind === "opportunities" ? (
        <CrmOpportunities />
      ) : page.kind === "leads" ? (
        <CrmLeads />
      ) : (
        <CrmContacts customers={page.kind === "customers"} />
      )}
    </section>
  );
}
