import type { JSX } from "react";

import { LuInfo } from "react-icons/lu";

import { useTranslation } from "@/shared/hooks";

function MissingLinkedComment(): JSX.Element {
  const { t } = useTranslation();

  return (
    <p
      className="flex items-center gap-2 border-b bg-muted/50 px-4 py-3 text-sm text-muted-foreground sm:px-5"
      role="status"
    >
      <LuInfo aria-hidden="true" className="shrink-0" />

      {t("comment/thread.linked.missing")}
    </p>
  );
}

export default MissingLinkedComment;
