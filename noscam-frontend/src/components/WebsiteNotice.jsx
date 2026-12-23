import {
  PublicSettingText,
  usePublicWebsiteSettings,
} from './PublicWebsiteSettings'

export default function WebsiteNotice() {
  const values = usePublicWebsiteSettings()

  return (
    <>
      {values?.['notice.enabled'] && (
        <PublicSettingText
          settingKey="notice.message"
          label="Thông báo website"
          className="rounded-none border-x-0 text-center"
        />
      )}
      <PublicSettingText
        settingKey="maintenance.message"
        label="Thông báo bảo trì"
        className="rounded-none border-x-0 text-center"
      />
    </>
  )
}
