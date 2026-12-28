import type { JSX } from "react";

import { CircleAlert } from "lucide-react";

import { Alert, AlertDescription } from "@/shared/components/shadcn/ui/alert";
import { Button } from "@/shared/components/shadcn/ui/button";

import { useTranslation } from "@/shared/hooks";

import { cn } from "@/shared/lib/utils";

interface CommentLoadErrorProps {
  className?: string;
  message: string;
  onRetry: () => void;
}

function CommentLoadError(props: CommentLoadErrorProps): JSX.Element {
  const { className, message, onRetry } = props;

  const { t } = useTranslation();

  return (
    <Alert className={cn("w-auto", className)}>
      <CircleAlert aria-hidden="true" className="text-destructive! dark:text-red-400!" />

      <AlertDescription className="text-foreground">{message}</AlertDescription>

      <Button
        className="col-start-2 mt-2 cursor-pointer justify-self-start"
        onClick={onRetry}
        size="sm"
        type="button"
        variant="outline"
      >
        {t("comment/thread.list.retry")}
      </Button>
    </Alert>
  );
}

export default CommentLoadError;
