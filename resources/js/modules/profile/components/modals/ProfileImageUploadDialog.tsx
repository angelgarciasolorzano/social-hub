import { Button } from "@/shared/components/shadcn/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/shared/components/shadcn/ui/dialog";

import { useTranslation } from "@/shared/hooks";

import { cn } from "@/shared/lib/utils";

interface ImageUploadModalProps {
  preview: string;
  type: "profile" | "cover";
  onClose: () => void;
  onConfirm: () => void;
}

function ProfileImageUploadDialog({ preview, type, onClose, onConfirm }: ImageUploadModalProps) {
  const { t } = useTranslation();

  return (
    <Dialog onOpenChange={onClose} open>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>{t("profile/page.upload_dialog.title")}</DialogTitle>

          <DialogDescription>
            {type === "profile"
              ? t("profile/page.upload_dialog.profile_description")
              : t("profile/page.upload_dialog.cover_description")}
          </DialogDescription>
        </DialogHeader>

        <div className="flex justify-center">
          <img
            className={cn(
              "object-cover",
              type === "profile" ? "h-72 w-72 rounded-full" : "max-h-100 rounded-md",
            )}
            alt={t("profile/page.upload_dialog.preview_alt")}
            src={preview}
          />
        </div>

        <DialogFooter>
          <Button onClick={onClose} variant="outline">
            {t("profile/page.upload_dialog.cancel")}
          </Button>
          <Button onClick={onConfirm}>{t("profile/page.upload_dialog.confirm")}</Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

export default ProfileImageUploadDialog;
