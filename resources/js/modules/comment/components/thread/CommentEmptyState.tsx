import type { JSX } from "react";

import { useTranslation } from "@/shared/hooks";

function CommentEmptyState(): JSX.Element {
  const { t } = useTranslation();

  return (
    <div className="px-5 py-10 text-center">
      <p className="font-medium">{t("comment/thread.list.empty_title")}</p>

      <p className="mt-1 text-sm text-muted-foreground">
        {t("comment/thread.list.empty_description")}
      </p>
    </div>
  );
}

export default CommentEmptyState;
