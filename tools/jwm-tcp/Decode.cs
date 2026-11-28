using System;
using System.Globalization;
using System.IO;
using Jwm.Device.Lib2;

internal static class Decode
{
    private static int Main()
    {
        using (var buffer = new MemoryStream())
        {
            Console.OpenStandardInput().CopyTo(buffer);
            byte[] frame = buffer.ToArray();
            var device = new WmDevice();
            var records = device.parseData(frame, frame.Length);
            if (device.Devicetype != DeviceType.WMZG || device.ResponseBytes == null ||
                device.ResponseBytes.Length == 0 || records == null)
            {
                return 1;
            }

            Console.WriteLine(device.ReaderNumber);
            Console.WriteLine(BitConverter.ToString(device.ResponseBytes).Replace("-", ""));
            foreach (object item in records)
            {
                var record = (WMZGRecord)item;
                if (record.Recordtype == RecordType.Normal)
                {
                    Console.WriteLine("{0}\t{1}\t{2}", record.GuardID, record.AddressID,
                        record.ReadTime.ToString("yyyy-MM-ddTHH:mm:ss", CultureInfo.InvariantCulture));
                }
            }
            return 0;
        }
    }
}
